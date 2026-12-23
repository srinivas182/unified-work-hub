<?php

declare(strict_types=1);

namespace App\Modules\Property\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Contracts\People;
use App\Modules\Property\Models\Lease;
use App\Modules\Property\Models\Repair;
use App\Modules\Property\Models\Unit;
use App\Modules\Property\Notifications\OwnerApprovalAsked;
use App\Modules\Property\Notifications\RepairUpdate;
use App\Modules\Property\Permissions;
use App\Modules\Work\Contracts\JobRef;
use App\Modules\Work\Contracts\Jobs;
use App\Support\Http\ProblemException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Repairs on work orders (Sprint 28A, ADR-0070). The tenant's WhatsApp report
 * becomes a ticket and a work order (Service desk); here the work order gets a
 * unit and a contractor:
 *
 * 1. The contractor gets a link (by WhatsApp) and quotes from it, with photos.
 * 2. Up to the unit's limit the quote is approved at once; over it, the owner
 *    gets a one-tap link by email and WhatsApp and approves or declines.
 * 3. The contractor marks it fixed from the same link with an "after" photo;
 *    the work order is done, the ticket is fixed and the tenant is asked to rate it.
 *
 * Nobody needs to phone anybody; every step is on the work order's history.
 */
final readonly class Repairs
{
    public function __construct(
        private PropertyAccess $property,
        private Jobs $jobs,
        private People $people,
        private AuditTrail $audit,
    ) {}

    /** @return array<string, mixed> */
    public function forJob(string $jobId): array
    {
        $job = $this->job($jobId);
        $r = Repair::query()->where('job_id', $job->id)->first();
        $canManage = $this->property->can(Permissions::MANAGE, $job->companyId);

        return ['can_manage' => $canManage, 'repair' => $r instanceof Repair ? $this->present($r) : null,
            'suggested_unit' => $r instanceof Repair ? null : $this->suggest($job)];
    }

    /**
     * Links the work order to a unit and asks a contractor for a quote. Asking again
     * (another contractor) makes a new link, so the old one stops working.
     *
     * @return array<string, mixed>
     */
    public function ask(string $jobId, string $unitId, string $contractorName, ?string $contractorPhone): array
    {
        $job = $this->job($jobId);
        $this->property->assert(Permissions::MANAGE, $job->companyId, 'Only owners, admins and property managers send repairs to contractors.');
        $unit = Unit::query()->where('company_id', $job->companyId)->whereNull('archived_at')->find($unitId);
        if (! $unit instanceof Unit) {
            throw PropertyAccess::invalid('unit_id', 'Choose the unit for this repair.');
        }
        $name = PropertyAccess::clean($contractorName, 120) ?? throw PropertyAccess::invalid('contractor_name', 'Enter the contractor’s name.');
        $phone = PropertyAccess::phone($contractorPhone);
        $token = Str::random(48);
        $r = DB::transaction(function () use ($job, $unit, $name, $phone, $token): Repair {
            $r = Repair::query()->where('job_id', $job->id)->lockForUpdate()->first() ?? new Repair(['company_id' => $job->companyId, 'job_id' => $job->id, 'quote_photos' => [], 'fixed_photos' => []]);
            if ($r->status === 'fixed') {
                throw new ProblemException(409, 'fixed', 'Already fixed', 'This repair is already fixed.');
            }
            $r->fill(['unit_id' => $unit->id, 'contractor_name' => $name, 'contractor_phone' => $phone, 'status' => 'asked', 'token_hash' => hash('sha256', $token),
                'quote_minor' => null, 'quote_note' => null, 'quote_photos' => [], 'quoted_at' => null, 'owner_token_hash' => null, 'approved_by' => null, 'decided_by_name' => null,
                'decision_note' => null, 'decided_at' => null])->save();

            return $r;
        });
        $this->jobs->note($job->id, 'property.repair.asked', ['contractor' => $name], false);
        $this->audit->record('property.repair.asked', 'job', $job->id, $job->companyId, ['after' => ['contractor' => $name, 'unit' => $unit->label]]);
        $url = $this->property->webUrl($job->companyId, '/r/'.$token);
        $message = $this->property->brandName($job->companyId).": please quote for {$job->title} at ".Units::name($unit).($unit->address !== null ? " ({$unit->address})" : '')
            .". Send your price and mark it fixed here: {$url}";

        return ['url' => $url, 'message' => $message, 'whatsapp' => PropertyAccess::whatsApp($phone, $message), 'repair' => $this->present($r)];
    }

    /**
     * The manager approves a quote waiting for the owner (the owner said yes another way)
     * or a new owner link is made (the old one stops working).
     *
     * @return array<string, mixed>
     */
    public function ownerLink(string $id): array
    {
        $r = $this->find($id);
        $this->property->assert(Permissions::MANAGE, $r->company_id, 'Only owners, admins and property managers send repairs to owners.');
        if ($r->status !== 'waiting_owner') {
            throw new ProblemException(409, 'not-waiting', 'Not waiting', 'This repair isn’t waiting for the owner.');
        }
        $token = Str::random(48);
        $r->forceFill(['owner_token_hash' => hash('sha256', $token)])->save();

        return $this->ownerMessage($r, $token) + ['repair' => $this->present($r)];
    }

    /** @return array<string, mixed> */
    public function approve(string $id): array
    {
        $r = $this->find($id);
        $this->property->assert(Permissions::MANAGE, $r->company_id, 'Only owners, admins and property managers approve repairs.');
        if (! in_array($r->status, ['quoted', 'waiting_owner'], true)) {
            throw new ProblemException(409, 'not-quoted', 'Nothing to approve', 'There’s no quote waiting on this repair.');
        }
        $r->forceFill(['status' => 'approved', 'approved_by' => 'manager', 'decided_by_name' => $this->property->myName(), 'decided_at' => Carbon::now(), 'owner_token_hash' => null])->save();
        $this->jobs->note($r->job_id, 'property.repair.approved', ['by' => $r->decided_by_name], false);
        $this->audit->record('property.repair.approved', 'job', $r->job_id, $r->company_id, ['after' => ['by' => 'manager']]);

        return $this->present($r);
    }

    // --- the contractor's page ---

    /** @return array<string, mixed> */
    public function contractorPage(string $token): array
    {
        return $this->withToken('token_hash', $token, function (Repair $r): array {
            $job = $this->jobs->findForPlatform([$r->job_id])[$r->job_id] ?? null;
            $unit = Unit::query()->find($r->unit_id);
            // The tenant's contact details only once the work is approved (POPIA: the minimum, when needed).
            $lease = in_array($r->status, ['approved', 'fixed'], true) ? Lease::query()->where('unit_id', $r->unit_id)->where('status', 'active')->first() : null;

            return ['company' => $this->property->brand($r->company_id), 'job' => $job?->title, 'reference' => $job?->reference,
                'unit' => $unit instanceof Unit ? Units::name($unit) : null, 'address' => $unit?->address, 'status' => $r->status, 'contractor' => $r->contractor_name,
                'quote_minor' => $r->quote_minor, 'quote_note' => $r->quote_note, 'decision_note' => $r->status === 'declined' ? $r->decision_note : null,
                'tenant' => $lease instanceof Lease ? ['name' => $lease->tenant_name, 'phone' => $lease->tenant_phone] : null,
                'fixed_at' => $r->fixed_at?->toIso8601String(), 'fixed_photos' => $this->property->photoUrls($r->fixed_photos)];
        });
    }

    /**
     * @param  list<UploadedFile>  $photos
     * @return array<string, mixed>
     */
    public function quote(string $token, int $amountMinor, ?string $note, array $photos): array
    {
        if ($amountMinor <= 0) {
            throw PropertyAccess::invalid('amount_minor', 'Enter your price, including VAT if you charge it.');
        }

        return $this->withToken('token_hash', $token, function (Repair $r) use ($amountMinor, $note, $photos): array {
            if ($r->status !== 'asked' && $r->status !== 'quoted' && $r->status !== 'waiting_owner') {
                throw new ProblemException(409, 'decided', 'Already decided', 'This quote has already been answered.');
            }
            $unit = Unit::query()->find($r->unit_id) ?? throw new ProblemException(404, 'link-not-found', 'Link not found', 'This link isn’t valid any more.');
            $paths = array_map(fn (UploadedFile $f): string => $this->property->storePhoto($f, $r->company_id, 'repairs/'.$r->id), array_slice($photos, 0, 4));
            $overLimit = $amountMinor > $unit->approval_limit_minor;
            $ownerToken = $overLimit ? Str::random(48) : null;
            $r->forceFill(['quote_minor' => $amountMinor, 'quote_note' => PropertyAccess::clean($note, 500), 'quote_photos' => array_values($paths), 'quoted_at' => Carbon::now(),
                'status' => $overLimit ? 'waiting_owner' : 'approved', 'approved_by' => $overLimit ? null : 'limit',
                'decided_at' => $overLimit ? null : Carbon::now(), 'owner_token_hash' => $ownerToken !== null ? hash('sha256', $ownerToken) : null])->save();
            $this->jobs->note($r->job_id, 'property.repair.quoted', ['contractor' => $r->contractor_name, 'amount' => PropertyAccess::rand($amountMinor)], false);
            $this->audit->record('property.repair.quoted', 'job', $r->job_id, $r->company_id, ['after' => ['amount_minor' => $amountMinor, 'over_limit' => $overLimit]]);
            if ($ownerToken !== null) {
                $owner = $this->ownerMessage($r, $ownerToken);
                if ($unit->owner_email !== null) {
                    Notification::route('mail', $unit->owner_email)->notify(new OwnerApprovalAsked($this->property->brandName($r->company_id), Units::name($unit), (string) $this->title($r),
                        PropertyAccess::rand($amountMinor), $owner['url']));
                }
                $this->tell($r, 'The quote for '.Units::name($unit).' is '.PropertyAccess::rand($amountMinor).', over the owner’s limit: it’s waiting for the owner'.($unit->owner_email !== null ? ' (emailed)' : '').'.');
            } else {
                $this->audit->record('property.repair.approved', 'job', $r->job_id, $r->company_id, ['after' => ['by' => 'limit']]);
                $this->tell($r, 'The quote for '.Units::name($unit).' is '.PropertyAccess::rand($amountMinor).', within the owner’s limit: the contractor can go ahead.');
            }

            return ['status' => $r->status];
        });
    }

    /**
     * @param  list<UploadedFile>  $photos
     * @return array<string, mixed>
     */
    public function fixed(string $token, ?string $note, array $photos): array
    {
        if ($photos === []) {
            throw PropertyAccess::invalid('photos', 'Add a photo of the finished work.');
        }

        return $this->withToken('token_hash', $token, function (Repair $r) use ($note, $photos): array {
            if ($r->status !== 'approved') {
                throw new ProblemException(409, 'not-approved', $r->status === 'fixed' ? 'Already fixed' : 'Not approved yet',
                    $r->status === 'fixed' ? 'This repair is already marked fixed. Thank you.' : 'Wait for the go-ahead before you start.');
            }
            $paths = array_map(fn (UploadedFile $f): string => $this->property->storePhoto($f, $r->company_id, 'repairs/'.$r->id), array_slice($photos, 0, 6));
            $r->forceFill(['status' => 'fixed', 'fixed_note' => PropertyAccess::clean($note, 500), 'fixed_photos' => array_values($paths), 'fixed_at' => Carbon::now()])->save();
            $this->jobs->note($r->job_id, 'property.repair.fixed', ['contractor' => $r->contractor_name], false);
            $this->audit->record('property.repair.fixed', 'job', $r->job_id, $r->company_id, ['after' => ['photos' => count($paths)]]);
            try {
                // Done: the tenant's ticket is marked fixed and they're asked to rate it (Service desk).
                $this->jobs->setStatus($r->job_id, 'done', true);
            } catch (ProblemException) {
                // A work order type without "done": the manager closes it by hand.
            }
            $this->tell($r, ($r->contractor_name ?? 'The contractor').' marked '.$this->title($r).' fixed.');

            return ['status' => $r->status];
        });
    }

    // --- the owner's page ---

    /** @return array<string, mixed> */
    public function ownerPage(string $token): array
    {
        return $this->withToken('owner_token_hash', $token, function (Repair $r): array {
            $unit = Unit::query()->find($r->unit_id);

            return ['company' => $this->property->brand($r->company_id), 'job' => $this->title($r), 'unit' => $unit instanceof Unit ? Units::name($unit) : null,
                'owner' => $unit?->owner_name, 'limit_minor' => $unit?->approval_limit_minor, 'contractor' => $r->contractor_name, 'quote_minor' => $r->quote_minor,
                'quote_note' => $r->quote_note, 'status' => $r->status, 'decided_by' => $r->decided_by_name, 'decided_at' => $r->decided_at?->toIso8601String(),
                'photos' => $this->property->photoUrls($r->quote_photos)];
        });
    }

    /** @return array<string, mixed> */
    public function ownerDecide(string $token, bool $approve, string $name, ?string $note, ?string $ip): array
    {
        $name = trim($name);
        if (mb_strlen($name) < 2) {
            throw PropertyAccess::invalid('name', 'Type your name.');
        }
        if (! $approve && ($note === null || mb_strlen(trim($note)) < 3)) {
            throw PropertyAccess::invalid('note', 'Say why, so the agent can find another way.');
        }

        return $this->withToken('owner_token_hash', $token, function (Repair $r) use ($approve, $name, $note, $ip): array {
            if ($r->status !== 'waiting_owner') {
                throw new ProblemException(409, 'decided', 'Already answered', 'This repair has already been answered. Thank you.');
            }
            $r->forceFill(['status' => $approve ? 'approved' : 'declined', 'approved_by' => $approve ? 'owner' : null, 'decided_by_name' => mb_substr($name, 0, 120),
                'decision_note' => PropertyAccess::clean($note, 300), 'decided_at' => Carbon::now()])->save();
            $this->jobs->note($r->job_id, $approve ? 'property.repair.approved' : 'property.repair.declined', ['by' => $r->decided_by_name], false);
            $this->audit->record($approve ? 'property.repair.approved' : 'property.repair.declined', 'job', $r->job_id, $r->company_id, ['after' => ['by' => 'owner', 'name' => $r->decided_by_name, 'ip' => $ip]]);
            $this->tell($r, $approve ? "The owner ({$r->decided_by_name}) approved {$this->title($r)}: the contractor can go ahead." : "The owner ({$r->decided_by_name}) declined {$this->title($r)}: ".(string) $r->decision_note);

            return ['status' => $r->status];
        });
    }

    // --- helpers ---

    /** @return array<string, mixed> */
    public function present(Repair $r): array
    {
        $unit = Unit::query()->find($r->unit_id);

        return ['id' => $r->id, 'job_id' => $r->job_id, 'unit' => $unit instanceof Unit ? ['id' => $unit->id, 'name' => Units::name($unit), 'limit_minor' => $unit->approval_limit_minor,
            'owner_name' => $unit->owner_name, 'owner_phone' => $unit->owner_phone, 'owner_email' => $unit->owner_email] : null,
            'contractor_name' => $r->contractor_name, 'contractor_phone' => $r->contractor_phone, 'status' => $r->status, 'quote_minor' => $r->quote_minor, 'quote_note' => $r->quote_note,
            'quote_photos' => $this->property->photoUrls($r->quote_photos), 'quoted_at' => $r->quoted_at?->toIso8601String(), 'approved_by' => $r->approved_by, 'decided_by' => $r->decided_by_name, 'decision_note' => $r->decision_note,
            'decided_at' => $r->decided_at?->toIso8601String(), 'fixed_note' => $r->fixed_note, 'fixed_photos' => $this->property->photoUrls($r->fixed_photos),
            'fixed_at' => $r->fixed_at?->toIso8601String(), 'asked_at' => $r->updated_at?->toIso8601String()];
    }

    /**
     * Guesses the unit from the work order's own fields: the unit name, or the tenant's cell number.
     *
     * @return array{id: string, name: string, why: string}|null
     */
    private function suggest(JobRef $job): ?array
    {
        $fields = $this->jobs->brief($job->id)->customFields ?? [];
        $phone = is_string($fields['tenant_phone'] ?? null) ? $fields['tenant_phone'] : null;
        if ($phone !== null && $phone !== '') {
            try {
                $e164 = PropertyAccess::phone($phone);
                $lease = Lease::query()->where('company_id', $job->companyId)->where('status', 'active')->where('tenant_phone', $e164)->first();
                $unit = $lease instanceof Lease ? Unit::query()->find($lease->unit_id) : null;
                if ($unit instanceof Unit) {
                    return ['id' => $unit->id, 'name' => Units::name($unit), 'why' => "{$lease->tenant_name}’s cell number"];
                }
            } catch (ProblemException) {
                // Not a cell number: try the unit name.
            }
        }
        $label = is_string($fields['unit'] ?? null) ? mb_strtolower(trim($fields['unit'])) : '';
        if ($label !== '') {
            foreach (Unit::query()->where('company_id', $job->companyId)->whereNull('archived_at')->limit(500)->get() as $u) {
                if (mb_strtolower($u->label) === $label || mb_strtolower(Units::name($u)) === $label) {
                    return ['id' => $u->id, 'name' => Units::name($u), 'why' => 'the unit on the work order'];
                }
            }
        }

        return null;
    }

    /** @return array{url: string, message: string, whatsapp: string} */
    private function ownerMessage(Repair $r, string $token): array
    {
        $unit = Unit::query()->find($r->unit_id);
        $url = $this->property->webUrl($r->company_id, '/o/'.$token);
        $message = $this->property->brandName($r->company_id).': '.($r->contractor_name ?? 'The contractor').' quoted '.PropertyAccess::rand((int) $r->quote_minor)
            .' for '.$this->title($r).($unit instanceof Unit ? ' at '.Units::name($unit) : '').'. Approve or decline here: '.$url;

        return ['url' => $url, 'message' => $message, 'whatsapp' => PropertyAccess::whatsApp($unit?->owner_phone, $message)];
    }

    /** Tells the work order's owner (or the managers) what happened. */
    private function tell(Repair $r, string $sentence): void
    {
        $brief = $this->jobs->brief($r->job_id);
        $to = $brief?->ownerId !== null ? [$brief->ownerId] : $this->property->managers($r->company_id);
        $this->people->notify($to, new RepairUpdate($sentence, $this->property->webUrl($r->company_id, '/jobs/'.$r->job_id)));
    }

    private function title(Repair $r): ?string
    {
        return ($this->jobs->findForPlatform([$r->job_id])[$r->job_id] ?? null)?->title;
    }

    private function job(string $jobId): JobRef
    {
        return $this->jobs->find($jobId) ?? throw new ProblemException(404, 'not-found', 'Not found', 'This work order doesn’t exist or you can’t see it.');
    }

    private function find(string $id): Repair
    {
        $r = Repair::query()->find($id) ?? throw new ProblemException(404, 'not-found', 'Not found', 'This repair doesn’t exist.');
        $this->job($r->job_id);

        return $r;
    }

    /**
     * @template T
     *
     * @param  \Closure(Repair): T  $work
     * @return T
     */
    private function withToken(string $column, string $token, \Closure $work): mixed
    {
        return $this->property->acrossCompanies(function () use ($column, $token, $work): mixed {
            $r = strlen($token) === 48 ? Repair::query()->where($column, hash('sha256', $token))->first() : null;

            return $r instanceof Repair ? $work($r) : throw new ProblemException(404, 'link-not-found', 'Link not found', 'This link isn’t valid any more. Ask for a new one.');
        });
    }
}
