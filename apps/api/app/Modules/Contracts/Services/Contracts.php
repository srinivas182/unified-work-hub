<?php

declare(strict_types=1);

namespace App\Modules\Contracts\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Clients\Contracts\ClientDirectory;
use App\Modules\Contracts\Models\Contract;
use App\Modules\Contracts\Models\Due;
use App\Modules\Contracts\Models\Event;
use App\Modules\Contracts\Notifications\ContractNews;
use App\Modules\Contracts\Permissions;
use App\Modules\Identity\Contracts\Access;
use App\Modules\Identity\Contracts\People;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Work\Contracts\Jobs;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Filesystem\Factory as Filesystems;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Contracts and renewal alerts (Sprint 43B, ADR-0122). At the lead time the
 * owner chose before the last day to give notice, a job "Decide on renewal" goes to them, with
 * reminders a week before and on the day. Contracts that renew on their own
 * move to the next period on their end date; ones that won't renew close.
 */
final readonly class Contracts
{
    public const TZ = 'Africa/Johannesburg';

    /** How early the owner can ask to hear, in days before the notice date. */
    public const ALERT_CHOICES = [14, 30, 60, 90];

    /** Plain words for what changed, for the contract's history. */
    private const WORDS = ['alert_days' => 'when the owner is told', 'notice_days' => 'notice needed', 'ends_on' => 'end date', 'starts_on' => 'start date',
        'party_name' => 'name', 'party_kind' => 'client or supplier', 'renewal' => 'what happens at the end', 'renew_months' => 'renewal length', 'value_minor' => 'value',
        'value_period' => 'value period', 'owner_id' => 'who looks after it'];

    public function __construct(
        private Access $access,
        private AuthFactory $auth,
        private People $people,
        private Jobs $jobs,
        private ClientDirectory $clients,
        private Organisations $organisations,
        private AuditTrail $audit,
        private Filesystems $files,
        private TenantContextManager $tenancy,
    ) {}

    /** Today's date in South Africa, at midnight UTC like the stored dates, so dates compare as dates. */
    public static function today(): Carbon
    {
        return Carbon::parse(Carbon::now(self::TZ)->toDateString(), 'UTC');
    }

    /** @return array{contracts: list<array<string, mixed>>, summary: array<string, int>} */
    public function list(string $companyId, ?string $kind): array
    {
        $this->assertSee($companyId);
        $rows = Contract::query()->where('company_id', $companyId)->when($kind !== null, fn ($q) => $q->where('party_kind', $kind))
            ->orderByRaw("status = 'ended'")->orderByRaw('ends_on is null')->orderBy('ends_on')->limit(500)->get();
        $names = $this->people->names(array_values(array_unique(array_filter($rows->pluck('owner_id')->all(), 'is_string'))));
        $active = $rows->where('status', '!=', 'ended');
        $soon = $active->filter(fn (Contract $c): bool => ($d = $c->decideBy()) !== null && $d->lte(self::today()->addDays(90)));

        return ['contracts' => array_values($rows->map(fn (Contract $c): array => $this->present($c, $names))->all()),
            'summary' => ['active' => $active->count(), 'decide_90' => $soon->count(), 'overdue' => $active->filter(fn (Contract $c): bool => ($d = $c->decideBy()) !== null && $d->lt(self::today()) && $c->renewal !== 'auto' && $c->status === 'active')->count(),
                'yearly_minor' => (int) $active->sum(fn (Contract $c): int => $c->yearlyMinor() ?? 0)]];
    }

    /** @return array<string, mixed> */
    public function show(string $id): array
    {
        $c = $this->contract($id);
        $names = $this->people->names(array_values(array_filter([$c->owner_id], 'is_string')));
        $events = Event::query()->where('contract_id', $c->id)->orderByDesc('created_at')->limit(100)->get();
        $by = $this->people->names(array_values(array_unique(array_filter($events->pluck('by_user')->all(), 'is_string'))));

        return [...$this->present($c, $names), 'notes' => $c->notes, 'file' => $c->file_path !== null ? ['name' => $c->file_name, 'url' => $this->fileUrl($c)] : null,
            'events' => array_values($events->map(fn (Event $e): array => ['kind' => $e->kind, 'note' => $e->note, 'at' => $e->created_at->toIso8601String(),
                'by' => $e->by_user !== null ? ($by[$e->by_user] ?? 'Someone') : 'Automatically'])->all()),
            'can_manage' => $this->can(Permissions::MANAGE, $c->company_id)];
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    public function create(string $companyId, array $d): array
    {
        $this->assertManage($companyId);
        $fields = $this->fields($d, $companyId);
        $c = Contract::query()->create([...$fields, 'company_id' => $companyId, 'status' => 'active', 'alerts_done' => [], 'created_by' => $this->me(),
            'owner_id' => $fields['owner_id'] ?? $this->me()]);
        $this->event($c, 'added', null);
        $this->audit->record('contracts.contract.added', 'contract', $c->id, $companyId, ['after' => ['title' => $c->title, 'party' => $c->party_name]]);
        $this->check($c);

        return $this->show($c->id);
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    public function update(string $id, array $d): array
    {
        $c = $this->contract($id);
        $this->assertManage($c->company_id);
        $c->fill($this->fields($d, $c->company_id));
        $changed = array_keys($c->getDirty());
        $c->save();
        if ($changed !== []) {
            $this->event($c, 'changed', 'Changed '.implode(', ', array_map(fn (string $k): string => self::WORDS[$k] ?? str_replace('_', ' ', $k), $changed)));
            $this->audit->record('contracts.contract.changed', 'contract', $c->id, $c->company_id, ['after' => array_intersect_key($c->getAttributes(), array_flip($changed))]);
        }
        $this->check($c);

        return $this->show($c->id);
    }

    /**
     * Renews it: to a new end date, or for another period. The open renewal job is closed.
     *
     * @return array<string, mixed>
     */
    public function renew(string $id, ?string $until): array
    {
        $c = $this->contract($id);
        $this->assertManage($c->company_id);
        if ($c->ends_on === null) {
            throw self::invalid('ends_on', 'This contract has no end date to renew.');
        }
        $new = $until !== null ? Carbon::parse($until) : $c->ends_on->copy()->addMonths($c->renew_months);
        if ($new->lte($c->ends_on)) {
            throw self::invalid('until', 'The new end date must be after '.$c->ends_on->format('j M Y').'.');
        }
        $old = $c->ends_on->format('j M Y');
        $c->fill(['ends_on' => $new, 'status' => 'active'])->save();
        $this->closeJob($c);
        $this->event($c, 'renewed', "Renewed until {$new->format('j M Y')} (was {$old})");
        $this->audit->record('contracts.contract.renewed', 'contract', $c->id, $c->company_id, ['after' => ['ends_on' => $new->toDateString()]]);
        $this->check($c);

        return $this->show($c->id);
    }

    /**
     * Won't renew: it runs to its end date, then closes.
     *
     * @return array<string, mixed>
     */
    public function endAt(string $id): array
    {
        $c = $this->contract($id);
        $this->assertManage($c->company_id);
        $c->fill(['status' => $c->ends_on !== null && $c->ends_on->gt(self::today()) ? 'ending' : 'ended'])->save();
        $this->closeJob($c);
        $this->event($c, $c->status === 'ended' ? 'ended' : 'ending', $c->status === 'ended' ? 'Ended' : 'Won’t renew; ends '.$c->ends_on?->format('j M Y'));
        $this->audit->record('contracts.contract.ending', 'contract', $c->id, $c->company_id, ['after' => ['status' => $c->status]]);
        $this->check($c);

        return $this->show($c->id);
    }

    /** @return array<string, mixed> */
    public function attach(string $id, UploadedFile $file): array
    {
        $c = $this->contract($id);
        $this->assertManage($c->company_id);
        $ext = strtolower($file->getClientOriginalExtension() ?: 'pdf');
        if (! in_array($ext, ['pdf', 'docx', 'doc', 'jpg', 'jpeg', 'png'], true) || (int) $file->getSize() > 20 * 1024 * 1024) {
            throw self::invalid('file', 'Add the contract as a PDF, Word document or photo, up to 20 MB.');
        }
        $context = $this->tenancy->current() ?? throw new \LogicException('No workspace.');
        $path = sprintf('%s/%s/contracts/%s/%s.%s', $context->groupId, $c->company_id, $c->id, Str::uuid7(), $ext);
        $this->disk()->putFileAs(dirname($path), $file, basename($path));
        $c->fill(['file_path' => $path, 'file_name' => mb_substr($file->getClientOriginalName(), 0, 160)])->save();
        $this->event($c, 'file', 'Signed copy added: '.$c->file_name);
        $this->audit->record('contracts.contract.file', 'contract', $c->id, $c->company_id, ['after' => ['file' => $c->file_name]]);

        return $this->show($c->id);
    }

    public function disk(): Filesystem
    {
        return $this->files->disk((string) config('uwh.work.attachments_disk', 'local'));
    }

    /**
     * The morning run: renewal jobs, reminders, renewing on their own, and closing ones that won't renew.
     *
     * @param  list<string>  $ids
     */
    public function runDue(array $ids): int
    {
        $n = 0;
        foreach (Contract::query()->whereIn('id', $ids)->get() as $c) {
            $n += $this->check($c);
        }

        return $n;
    }

    /** Does what's due now for one contract and keeps the morning schedule current. */
    public function check(Contract $c): int
    {
        $today = self::today();
        $n = 0;
        $done = $c->alerts_done;
        $endsOn = $c->ends_on;
        if ($c->status !== 'ended' && $endsOn !== null && $endsOn->lte($today)) {
            if ($c->status === 'active' && $c->renewal === 'auto') {
                while ($endsOn->lte($today)) {
                    $endsOn = $endsOn->copy()->addMonths(max(1, $c->renew_months));
                }
                $c->ends_on = $endsOn;
                $c->save();
                $this->closeJob($c);
                $this->event($c, 'auto_renewed', 'Renewed on its own until '.$endsOn->format('j M Y'));
                $this->tell($c, 'auto_renewed');
            } else {
                $c->fill(['status' => 'ended'])->save();
                $this->closeJob($c);
                $this->event($c, 'ended', 'Ended '.$endsOn->format('j M Y'));
                $this->tell($c, 'ended');
            }
            $n++;
        }
        $decide = $c->status === 'active' ? $c->decideBy() : null;
        if ($decide !== null) {
            $left = (int) $today->diffInDays($decide, false);
            $key = $decide->toDateString();
            if ($left <= $c->alert_days && ! in_array("job:{$key}", $done, true)) {
                if ($c->job_id === null) {
                    $job = $this->jobs->createJob($c->company_id, null, ($c->renewal === 'none' ? 'Contract ends: ' : 'Decide on renewal: ').$c->title, $this->jobText($c),
                        'normal', $c->client_id, $c->owner_id, 'contracts', $c->id, "Contract {$c->title}", true);
                    $c->job_id = $job->id;
                }
                $done[] = "job:{$key}";
                $this->event($c, 'alert', ($c->renewal === 'auto' ? 'Renews on its own on ' : 'Ends on ').$c->ends_on?->format('j M Y').'; decide by '.$decide->format('j M Y'));
                $this->tell($c, 'decide', $left);
                $n++;
            }
            foreach ([7, 0] as $days) {
                if ($left <= $days && $left >= -3 && ! in_array("remind:{$key}:{$days}", $done, true)) {
                    $done[] = "remind:{$key}:{$days}";
                    $this->tell($c, 'decide', $left);
                    $n++;
                }
            }
        }
        if ($done !== $c->alerts_done || $c->isDirty()) {
            $c->forceFill(['alerts_done' => array_values(array_slice($done, -40))])->save();
        }
        $this->schedule($c);

        return $n;
    }

    private function schedule(Contract $c): void
    {
        $next = null;
        $decide = $c->status === 'active' ? $c->decideBy() : null;
        if ($decide !== null) {
            $key = $decide->toDateString();
            foreach (['job' => $c->alert_days, '7' => 7, '0' => 0] as $tag => $days) {
                $mark = $tag === 'job' ? "job:{$key}" : "remind:{$key}:{$days}";
                if (! in_array($mark, $c->alerts_done, true)) {
                    $on = $decide->copy()->subDays($days);
                    $next = $next === null || $on->lt($next) ? $on : $next;
                }
            }
        }
        if ($c->status !== 'ended' && $c->ends_on !== null) {
            $next = $next === null || $c->ends_on->lt($next) ? $c->ends_on->copy() : $next;
        }
        if ($next === null) {
            Due::query()->where('item_id', $c->id)->delete();

            return;
        }
        $context = $this->tenancy->current() ?? throw new \LogicException('No workspace.');
        Due::query()->updateOrCreate(['item_id' => $c->id], ['group_id' => $context->groupId, 'remind_on' => ($next->lt(self::today()) ? self::today() : $next)->toDateString()]);
    }

    private function tell(Contract $c, string $kind, int $left = 0): void
    {
        $to = array_values(array_unique(array_filter([$c->owner_id, ...$this->people->withRole('company_owner', $c->company_id)], 'is_string')));
        $this->people->notify($to, (new ContractNews($kind, $c->title, $c->party_name, $c->renewal, $c->ends_on?->format('j M Y'), $c->decideBy()?->format('D j M Y'), $left))
            ->withBrand($this->organisations->mailBrand($c->company_id)));
    }

    private function jobText(Contract $c): string
    {
        $ends = $c->ends_on?->format('j F Y');
        $decide = $c->decideBy()?->format('j F Y');
        $what = match ($c->renewal) {
            'auto' => "It renews on its own on {$ends} for another {$c->renew_months} months unless notice is given by {$decide}.",
            'none' => "It ends on {$ends}.",
            default => "It ends on {$ends} unless it's renewed. Decide by {$decide}.",
        };

        return "{$c->title} with {$c->party_name}.\n\n{$what}\n\nOpen the contract in Contracts to renew it, or to mark that it won't be renewed.";
    }

    private function closeJob(Contract $c): void
    {
        if ($c->job_id !== null) {
            $this->jobs->complete($c->job_id, true);
            $c->forceFill(['job_id' => null])->save();
        }
    }

    private function event(Contract $c, string $kind, ?string $note): void
    {
        Event::query()->create(['company_id' => $c->company_id, 'contract_id' => $c->id, 'kind' => $kind, 'note' => $note, 'by_user' => $this->userOrNull()]);
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    private function fields(array $d, string $companyId): array
    {
        $out = array_intersect_key($d, array_flip(['title', 'party_kind', 'client_id', 'party_name', 'reference', 'starts_on', 'ends_on', 'notice_days', 'alert_days', 'renewal', 'renew_months',
            'value_minor', 'value_period', 'owner_id', 'notes']));
        if (isset($out['owner_id']) && is_string($out['owner_id']) && ! $this->people->isAssignable($out['owner_id'], $companyId)) {
            throw self::invalid('owner_id', 'Pick someone in this company.');
        }
        if (isset($out['client_id']) && is_string($out['client_id']) && ! $this->clients->exists($out['client_id'])) {
            throw self::invalid('client_id', 'Pick one of your clients.');
        }
        foreach (['title', 'party_name', 'reference', 'notes'] as $k) {
            if (array_key_exists($k, $out)) {
                $out[$k] = is_string($out[$k]) && trim($out[$k]) !== '' ? trim($out[$k]) : null;
            }
        }
        $starts = $out['starts_on'] ?? null;
        $ends = $out['ends_on'] ?? null;
        if (is_string($starts) && is_string($ends) && $ends < $starts) {
            throw self::invalid('ends_on', 'The end date must be after the start date.');
        }

        return $out;
    }

    /**
     * @param  array<string, string>  $names
     * @return array<string, mixed>
     */
    private function present(Contract $c, array $names): array
    {
        $decide = $c->decideBy();
        $left = $decide !== null ? (int) self::today()->diffInDays($decide, false) : null;

        return ['id' => $c->id, 'company_id' => $c->company_id, 'title' => $c->title, 'party_kind' => $c->party_kind, 'client_id' => $c->client_id, 'party_name' => $c->party_name,
            'reference' => $c->reference, 'starts_on' => $c->starts_on->toDateString(), 'ends_on' => $c->ends_on?->toDateString(), 'notice_days' => $c->notice_days, 'alert_days' => $c->alert_days,
            'decide_by' => $decide?->toDateString(), 'decide_left' => $left, 'renewal' => $c->renewal, 'renew_months' => $c->renew_months, 'value_minor' => $c->value_minor,
            'value_period' => $c->value_period, 'yearly_minor' => $c->yearlyMinor(), 'owner_id' => $c->owner_id, 'owner' => $c->owner_id !== null ? ($names[$c->owner_id] ?? null) : null,
            'status' => $c->status, 'job_id' => $c->job_id, 'has_file' => $c->file_path !== null,
            'state' => $c->status === 'ended' ? 'ended' : ($c->status === 'ending' ? 'ending' : ($left === null ? 'open' : ($left < 0 ? 'overdue' : ($left <= $c->alert_days ? 'decide' : 'ok'))))];
    }

    private function fileUrl(Contract $c): string
    {
        return URL::temporarySignedRoute('api.v1.contracts.file', now()->addMinutes(30), ['p' => $c->file_path]);
    }

    private function contract(string $id): Contract
    {
        $c = Contract::query()->find($id);
        if (! $c instanceof Contract || ! $this->canSee($c->company_id)) {
            throw new ProblemException(404, 'not-found', 'Not found', 'That contract isn’t there, or you can’t see it.');
        }

        return $c;
    }

    private function can(string $permission, string $companyId): bool
    {
        return ! $this->access->isGuestIn($companyId) && in_array($companyId, $this->access->companiesWhere($permission), true);
    }

    private function canSee(string $companyId): bool
    {
        return $this->can(Permissions::VIEW, $companyId) || $this->can(Permissions::MANAGE, $companyId);
    }

    private function assertSee(string $companyId): void
    {
        if (! $this->canSee($companyId)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t see contracts for this company.');
        }
    }

    private function assertManage(string $companyId): void
    {
        if (! $this->can(Permissions::MANAGE, $companyId)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t change contracts for this company.');
        }
    }

    private function me(): string
    {
        return $this->userOrNull() ?? throw new ProblemException(401, 'unauthenticated', 'Sign in', 'Sign in first.');
    }

    private function userOrNull(): ?string
    {
        $id = $this->auth->guard()->id();

        return is_string($id) ? $id : null;
    }

    private static function invalid(string $field, string $message): ProblemException
    {
        return new ProblemException(422, 'validation', 'Some details need fixing', $message, ['errors' => [$field => [$message]]]);
    }
}
