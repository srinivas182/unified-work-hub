<?php

declare(strict_types=1);

namespace App\Modules\Assets\Services;

use App\Modules\Assets\Models\Asset;
use App\Modules\Assets\Models\Due;
use App\Modules\Assets\Models\Event;
use App\Modules\Assets\Models\Plan;
use App\Modules\Assets\Models\Trip;
use App\Modules\Assets\Notifications\PapersNews;
use App\Modules\Assets\Permissions;
use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Delivery\Contracts\DeliveryVans;
use App\Modules\Identity\Contracts\People;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Work\Contracts\Jobs;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Vehicles (Sprint 41B, ADR-0116): their papers (licence disc, roadworthy,
 * insurance) with a renewal job a month before and reminders after; a trip
 * logbook that moves the odometer, so service plans by kilometre fire by
 * themselves; and delivery vans brought over from Delivery.
 */
final readonly class Fleet
{
    public const PAPERS = [
        'disc_expires_on' => 'Licence disc',
        'roadworthy_expires_on' => 'Roadworthy',
        'insurance_expires_on' => 'Insurance',
    ];

    /** The renewal job is made this many days before; reminders follow if it isn't renewed. */
    public const JOB_DAYS = 30;

    public const REMIND_DAYS = [7, 0];

    public function __construct(
        private AssetsAccess $access,
        private Maintenance $maintenance,
        private Jobs $jobs,
        private People $people,
        private Organisations $organisations,
        private AuditTrail $audit,
        private TenantContextManager $tenancy,
        private DeliveryVans $vans,
    ) {}

    /**
     * Where each paper stands, for the vehicle page.
     *
     * @return list<array{key: string, label: string, expires_on: string, left_days: int, state: string}>
     */
    public static function papers(Asset $a): array
    {
        $out = [];
        foreach (self::PAPERS as $key => $label) {
            /** @var Carbon|null $on */
            $on = $a->getAttribute($key);
            if ($on !== null) {
                $left = (int) Maintenance::today()->diffInDays($on, false);
                $out[] = ['key' => $key, 'label' => $label, 'expires_on' => $on->toDateString(), 'left_days' => $left,
                    'state' => $left < 0 ? 'overdue' : ($left <= self::JOB_DAYS ? 'due' : 'ok')];
            }
        }

        return $out;
    }

    /**
     * The morning run for papers: renewal jobs a month before, reminders at a week and on the day.
     *
     * @param  list<string>  $assetIds
     */
    public function runPapers(array $assetIds): int
    {
        $n = 0;
        foreach (Asset::query()->whereIn('id', $assetIds)->where('status', '<>', 'retired')->get() as $a) {
            $n += $this->checkPapers($a);
        }

        return $n;
    }

    /** Makes what's due now for this vehicle's papers and keeps the morning schedule current. */
    public function checkPapers(Asset $a): int
    {
        $today = Maintenance::today();
        $done = $a->papers_done;
        $n = 0;
        foreach (self::papers($a) as $p) {
            $jobKey = "job:{$p['key']}:{$p['expires_on']}";
            if ($a->status !== 'retired' && $p['left_days'] <= self::JOB_DAYS && ! in_array($jobKey, $done, true)) {
                $owner = $a->holder_id !== null && $this->people->isAssignable($a->holder_id, $a->company_id) ? $a->holder_id : null;
                $job = $this->jobs->createFromSource($a->company_id, "Renew {$p['label']}: {$a->name}",
                    "The {$p['label']} for {$a->name}".($a->registration !== null ? " ({$a->registration})" : '').' expires on '.Carbon::parse($p['expires_on'])->format('j M Y').'.'
                    ."\n\nWhen it's renewed, put the new date on the vehicle in Equipment.", 'assets', $a->id, "Vehicle {$a->tag}", $owner);
                Event::query()->create(['company_id' => $a->company_id, 'asset_id' => $a->id, 'kind' => 'job_made', 'happened_on' => $today, 'job_id' => $job->id,
                    'note' => "{$p['label']} renewal job {$job->reference} made"]);
                $this->audit->record('assets.job.made', 'job', $job->id, $a->company_id, ['after' => ['asset' => $a->tag, 'paper' => $p['label']]]);
                $done[] = $jobKey;
                $n++;
            }
            foreach (self::REMIND_DAYS as $days) {
                $key = "remind:{$p['key']}:{$p['expires_on']}:{$days}";
                if ($p['left_days'] <= $days && $p['left_days'] >= ($days === 0 ? -365 : 0) && ! in_array($key, $done, true)) {
                    $to = array_values(array_unique(array_filter([$a->holder_id, ...$this->people->withRole('company_owner', $a->company_id), ...$this->people->withRole('company_admin', $a->company_id)], 'is_string')));
                    $this->people->notify($to, (new PapersNews($p['label'], $a->name, $a->registration, Carbon::parse($p['expires_on'])->format('D j M Y'), $p['left_days']))
                        ->withBrand($this->organisations->mailBrand($a->company_id)));
                    $done[] = $key;
                    $n++;
                }
            }
        }
        if ($done !== $a->papers_done) {
            $a->forceFill(['papers_done' => array_values(array_slice($done, -60))])->save();
        }
        $this->schedulePapers($a);

        return $n;
    }

    /**
     * Logs a trip; a closing reading past the odometer moves it (and fires service plans by kilometre).
     *
     * @param  array{trip_on: string, from_place: string, to_place: string, purpose: string, reason: string|null, odometer_start: int|null, odometer_end: int, job_id: string|null, client_ref: string|null}  $d
     * @return array<string, mixed>
     */
    public function logTrip(string $assetId, array $d): array
    {
        $a = $this->vehicle($assetId);
        if (! $this->access->can(Permissions::REPORT, $a->company_id) && ! $this->access->can(Permissions::MAINTAIN, $a->company_id)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t log trips for this company.');
        }
        if ($d['client_ref'] !== null && ($same = Trip::query()->where('company_id', $a->company_id)->where('client_ref', $d['client_ref'])->first()) instanceof Trip) {
            return $this->presentTrip($same, [$same->driver_id => $this->access->userId()]); // already received from this phone
        }
        if ($d['job_id'] !== null && $this->jobs->find($d['job_id'])?->companyId !== $a->company_id) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Pick a job in this company.', ['errors' => ['job_id' => ['Not in this company.']]]);
        }
        $start = $d['odometer_start'] ?? $a->meter_reading ?? throw new ProblemException(422, 'validation', 'Some details need fixing', 'Give the odometer at the start.', ['errors' => ['odometer_start' => ['Needed.']]]);
        if ($d['odometer_end'] <= $start) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'The odometer at the end must be more than at the start.', ['errors' => ['odometer_end' => ['More than the start.']]]);
        }
        if ($d['odometer_end'] - $start > 3000) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'That’s more than 3 000 km in one trip. Check the readings.', ['errors' => ['odometer_end' => ['Check the reading.']]]);
        }
        $trip = DB::transaction(fn (): Trip => Trip::query()->create(['company_id' => $a->company_id, 'asset_id' => $a->id, 'driver_id' => $this->access->userId(),
            'trip_on' => $d['trip_on'], 'from_place' => mb_substr(trim($d['from_place']), 0, 120), 'to_place' => mb_substr(trim($d['to_place']), 0, 120), 'purpose' => $d['purpose'],
            'reason' => $d['reason'] !== null ? mb_substr(trim($d['reason']), 0, 200) : null, 'odometer_start' => $start, 'odometer_end' => $d['odometer_end'],
            'job_id' => $d['job_id'], 'client_ref' => $d['client_ref']]));
        if ($a->meter_reading === null || $d['odometer_end'] > $a->meter_reading) {
            $this->maintenance->record($a, $d['odometer_end'], "Trip to {$trip->to_place}");
        }
        $this->audit->record('assets.trip.logged', 'asset', $a->id, $a->company_id, ['after' => ['km' => $trip->odometer_end - $trip->odometer_start, 'purpose' => $trip->purpose]]);

        return $this->presentTrip($trip, $this->people->names([$trip->driver_id]));
    }

    /**
     * A vehicle's trips in a period, with business and private kilometres.
     *
     * @return array{trips: list<array<string, mixed>>, business_km: int, private_km: int}
     */
    public function trips(string $assetId, string $from, string $to): array
    {
        $a = $this->vehicle($assetId);
        $trips = Trip::query()->where('asset_id', $a->id)->whereBetween('trip_on', [$from, $to])->orderByDesc('trip_on')->orderByDesc('odometer_end')->get();
        $names = $this->people->names(array_values(array_unique($trips->pluck('driver_id')->all())));

        return ['trips' => array_values($trips->map(fn (Trip $t): array => $this->presentTrip($t, $names))->all()),
            'business_km' => (int) $trips->where('purpose', 'business')->sum(fn (Trip $t): int => $t->odometer_end - $t->odometer_start),
            'private_km' => (int) $trips->where('purpose', 'private')->sum(fn (Trip $t): int => $t->odometer_end - $t->odometer_start)];
    }

    /** How many delivery vans can be brought over. */
    public function vansToMove(string $companyId): int
    {
        return $this->access->can(Permissions::MANAGE, $companyId) ? count($this->vans->toMove($companyId)) : 0;
    }

    /**
     * Brings the company's delivery vans over as vehicles, with their papers and the service date as a plan.
     *
     * @return array{moved: int}
     */
    public function moveVans(string $companyId): array
    {
        $this->access->assert(Permissions::MANAGE, $companyId, 'You can’t add vehicles for this company.');
        $moved = 0;
        foreach ($this->vans->toMove($companyId) as $van) {
            DB::transaction(function () use ($companyId, $van, &$moved): void {
                $existing = Asset::query()->where('company_id', $companyId)->where('registration', $van['registration'])->first();
                $a = $existing ?? Asset::query()->create(['company_id' => $companyId, 'tag' => $this->nextTag($companyId), 'kind' => 'vehicle',
                    'name' => trim($van['registration'].($van['description'] !== null ? ", {$van['description']}" : '')), 'registration' => $van['registration'],
                    'holder_id' => $van['driver_id'], 'disc_expires_on' => $van['disc_expires_on'], 'roadworthy_expires_on' => $van['roadworthy_expires_on'],
                    'meter_unit' => 'km', 'status' => 'in_use', 'papers_done' => [], 'created_by' => $this->access->userId()]);
                if ($van['service_due_on'] !== null && ! Plan::query()->where('asset_id', $a->id)->where('active', true)->exists()) {
                    $this->maintenance->addPlan($a->id, ['name' => 'Service', 'every_months' => 12, 'next_due_on' => $van['service_due_on']]);
                }
                Event::query()->create(['company_id' => $companyId, 'asset_id' => $a->id, 'kind' => 'note', 'happened_on' => Maintenance::today(),
                    'note' => 'Brought over from Delivery', 'by_user' => $this->access->userId()]);
                $this->vans->moved($companyId, $van['id'], $a->id);
                $this->checkPapers($a);
                $moved++;
            });
        }
        $this->audit->record('assets.vans.moved', 'company', $companyId, $companyId, ['after' => ['moved' => $moved]]);

        return ['moved' => $moved];
    }

    private function schedulePapers(Asset $a): void
    {
        $next = null;
        foreach (self::papers($a) as $p) {
            foreach ([self::JOB_DAYS, ...self::REMIND_DAYS] as $days) {
                $key = $days === self::JOB_DAYS ? "job:{$p['key']}:{$p['expires_on']}" : "remind:{$p['key']}:{$p['expires_on']}:{$days}";
                if (! in_array($key, $a->papers_done, true)) {
                    $on = Carbon::parse($p['expires_on'], 'Africa/Johannesburg')->subDays($days);
                    $next = $next === null || $on->lt($next) ? $on : $next;
                }
            }
        }
        $itemId = $a->id; // paper reminders share the morning schedule with plans; asset and plan ids never clash
        if ($next === null || $a->status === 'retired') {
            Due::query()->where('item_id', $itemId)->delete();

            return;
        }
        $context = $this->tenancy->current() ?? throw new \LogicException('No workspace.');
        Due::query()->updateOrCreate(['item_id' => $itemId], ['group_id' => $context->groupId, 'remind_on' => ($next->lt(Maintenance::today()) ? Maintenance::today() : $next)->toDateString()]);
    }

    private function vehicle(string $assetId): Asset
    {
        $a = Asset::query()->find($assetId);
        if ($a === null || ! $this->access->canSee($a->company_id)) {
            throw new ProblemException(404, 'not_found', 'Not found', 'That vehicle isn’t there, or you can’t see it.');
        }
        if ($a->kind !== 'vehicle' || $a->meter_unit !== 'km') {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Trips are for vehicles with an odometer.', ['errors' => ['asset' => ['Not a vehicle with an odometer.']]]);
        }

        return $a;
    }

    /**
     * @param  array<string, string>  $names
     * @return array<string, mixed>
     */
    private function presentTrip(Trip $t, array $names): array
    {
        return ['id' => $t->id, 'on' => $t->trip_on->toDateString(), 'from' => $t->from_place, 'to' => $t->to_place, 'purpose' => $t->purpose, 'reason' => $t->reason,
            'odometer_start' => $t->odometer_start, 'odometer_end' => $t->odometer_end, 'km' => $t->odometer_end - $t->odometer_start, 'job_id' => $t->job_id,
            'driver' => $names[$t->driver_id] ?? 'Someone'];
    }

    private function nextTag(string $companyId): string
    {
        $max = Asset::query()->where('company_id', $companyId)->where('tag', '~', '^A-[0-9]+$')->selectRaw('max(substring(tag from 3)::int) as n')->value('n');

        return sprintf('A-%04d', ((int) $max) + 1);
    }
}
