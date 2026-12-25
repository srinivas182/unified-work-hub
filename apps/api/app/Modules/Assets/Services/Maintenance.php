<?php

declare(strict_types=1);

namespace App\Modules\Assets\Services;

use App\Modules\Assets\Models\Asset;
use App\Modules\Assets\Models\Due;
use App\Modules\Assets\Models\Event;
use App\Modules\Assets\Models\Plan;
use App\Modules\Assets\Permissions;
use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Contracts\People;
use App\Modules\Work\Contracts\Jobs;
use App\Modules\Work\Events\JobClosed;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Planned maintenance (Sprint 41A, ADR-0115). A plan is due by date (every
 * so many months), by meter (every so many km or hours), or by whichever
 * comes first. When it comes into its lead window the job is made by itself,
 * once per round; closing the job as done records the service and works out
 * the next one. Date plans are checked each morning; meter plans the moment
 * a reading comes in.
 */
final readonly class Maintenance
{
    public function __construct(
        private AssetsAccess $access,
        private Jobs $jobs,
        private People $people,
        private AuditTrail $audit,
        private TenantContextManager $tenancy,
    ) {}

    public static function today(): Carbon
    {
        return Carbon::today('Africa/Johannesburg');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function addPlan(string $assetId, array $data): array
    {
        $a = $this->asset($assetId);
        $this->access->assert(Permissions::MAINTAIN, $a->company_id, 'You can’t set up maintenance for this company.');
        $this->assertSchedule($data, $a);
        $plan = DB::transaction(function () use ($a, $data): Plan {
            $p = new Plan(['company_id' => $a->company_id, 'asset_id' => $a->id, 'active' => true, 'make_job' => true, 'lead_days' => 14]);
            $this->fill($p, $data, $a);
            $p->save();
            Event::query()->create(['company_id' => $a->company_id, 'asset_id' => $a->id, 'kind' => 'note', 'happened_on' => self::today(), 'plan_id' => $p->id,
                'note' => "Plan added: {$p->name}, ".self::every($p, $a), 'by_user' => $this->access->userId()]);

            return $p;
        });
        $this->audit->record('assets.plan.created', 'asset', $a->id, $a->company_id, ['after' => ['plan' => $plan->name, 'every_months' => $plan->every_months, 'every_meter' => $plan->every_meter]]);
        $this->check($plan, $a);

        return $this->present($plan->refresh(), $a->refresh());
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function updatePlan(string $planId, array $data): array
    {
        [$p, $a] = $this->plan($planId);
        $this->access->assert(Permissions::MAINTAIN, $a->company_id, 'You can’t change maintenance for this company.');
        if (array_key_exists('active', $data) && $data['active'] === false) {
            $p->fill(['active' => false])->save();
            $this->audit->record('assets.plan.stopped', 'asset', $a->id, $a->company_id, ['after' => ['plan' => $p->name]]);
            $this->schedule($p, $a);

            return $this->present($p, $a);
        }
        $this->assertSchedule([...$p->only(['every_months', 'every_meter']), ...$data], $a);
        $this->fill($p, $data, $a);
        $p->save();
        $this->audit->record('assets.plan.changed', 'asset', $a->id, $a->company_id, ['after' => ['plan' => $p->name]]);
        $this->check($p, $a);

        return $this->present($p->refresh(), $a);
    }

    /**
     * A new meter reading (odometer or hour meter); meter plans are checked at once.
     *
     * @return array<string, mixed>
     */
    public function reading(string $assetId, int $reading, ?string $note): array
    {
        $a = $this->asset($assetId);
        if (! $this->access->can(Permissions::REPORT, $a->company_id) && ! $this->access->can(Permissions::MAINTAIN, $a->company_id)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t add readings for this company.');
        }
        if ($a->meter_unit === null) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'This asset has no meter. Choose kilometres or hours on it first.', ['errors' => ['reading' => ['No meter on this asset.']]]);
        }
        $this->record($a, $reading, $note);

        return ['meter_reading' => $a->meter_reading, 'plans' => array_values(Plan::query()->where('asset_id', $a->id)->where('active', true)->get()
            ->map(fn (Plan $p): array => $this->present($p, $a))->all())];
    }

    /**
     * Records a reading and checks meter plans (also used by trips, 41B). Refuses going backwards.
     */
    public function record(Asset $a, int $reading, ?string $note): void
    {
        DB::transaction(function () use ($a, $reading, $note): void {
            $locked = Asset::query()->whereKey($a->id)->lockForUpdate()->firstOrFail();
            if ($locked->meter_reading !== null && $reading < $locked->meter_reading) {
                throw new ProblemException(422, 'validation', 'Some details need fixing', 'The last reading was '.number_format($locked->meter_reading, 0, '.', ' ')." {$locked->meter_unit}. A new one can’t be lower.",
                    ['errors' => ['reading' => ['Lower than the last reading.']]]);
            }
            $locked->fill(['meter_reading' => $reading, 'meter_read_at' => Carbon::now()])->save();
            $a->meter_reading = $reading;
            $a->meter_read_at = $locked->meter_read_at;
            Event::query()->create(['company_id' => $a->company_id, 'asset_id' => $a->id, 'kind' => 'reading', 'happened_on' => self::today(), 'meter' => $reading,
                'note' => $note !== null ? mb_substr($note, 0, 500) : null, 'by_user' => $this->access->userIdOrNull()]);
        });
        foreach (Plan::query()->where('asset_id', $a->id)->where('active', true)->get() as $p) {
            $this->check($p, $a);
        }
    }

    /**
     * Records a service done without a job (or before the job), and works out the next one.
     *
     * @return array<string, mixed>
     */
    public function done(string $planId, ?string $on, ?int $meter, ?int $costMinor, ?string $note): array
    {
        [$p, $a] = $this->plan($planId);
        $this->access->assert(Permissions::MAINTAIN, $a->company_id, 'You can’t record maintenance for this company.');
        $this->complete($p, $a, $on !== null ? Carbon::parse($on, 'Africa/Johannesburg') : self::today(), $meter ?? $a->meter_reading, $p->job_id, $costMinor, $note);

        return $this->present($p->refresh(), $a->refresh());
    }

    /**
     * Makes the job now, even if the plan isn't in its lead window yet.
     *
     * @return array<string, mixed>
     */
    public function makeJobNow(string $planId): array
    {
        [$p, $a] = $this->plan($planId);
        $this->access->assert(Permissions::MAINTAIN, $a->company_id, 'You can’t make maintenance jobs for this company.');
        if ($p->job_id !== null) {
            throw new ProblemException(409, 'conflict', 'Already has a job', 'There’s already an open job for this round.');
        }
        $this->makeJob($p, $a);

        return $this->present($p->refresh(), $a);
    }

    /**
     * Logs a fault, repair, inspection or note. A fault can make a repair job straight away.
     *
     * @return array<string, mixed>
     */
    public function log(string $assetId, string $kind, ?string $on, string $note, ?int $costMinor, bool $makeJob): array
    {
        $a = $this->asset($assetId);
        $maintains = $this->access->can(Permissions::MAINTAIN, $a->company_id);
        if (! $maintains && ! ($kind === 'fault' && $this->access->can(Permissions::REPORT, $a->company_id))) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', $kind === 'fault' ? 'You can’t report faults for this company.' : 'You can’t record maintenance for this company.');
        }
        $job = null;
        if ($kind === 'fault' && $makeJob) {
            $job = $this->jobs->createFromSource($a->company_id, "Repair: {$a->name}", "Fault reported on {$a->name}, tag {$a->tag}:\n\n{$note}", 'assets', $a->id, "Asset {$a->tag}");
        }
        $e = Event::query()->create(['company_id' => $a->company_id, 'asset_id' => $a->id, 'kind' => $kind, 'happened_on' => $on !== null ? Carbon::parse($on) : self::today(),
            'meter' => $a->meter_reading, 'cost_minor' => $costMinor, 'job_id' => $job?->id, 'note' => mb_substr($note, 0, 500), 'by_user' => $this->access->userId()]);
        $this->audit->record("assets.{$kind}.logged", 'asset', $a->id, $a->company_id, ['after' => ['kind' => $kind, 'job_id' => $job?->id]]);

        return ['id' => $e->id, 'job' => $job !== null ? ['id' => $job->id, 'reference' => $job->reference] : null];
    }

    /**
     * Everything due and coming up across the company's assets, soonest first.
     *
     * @return list<array<string, mixed>>
     */
    public function overview(string $companyId): array
    {
        $this->access->assertSee($companyId);
        $assets = Asset::query()->where('company_id', $companyId)->where('status', '<>', 'retired')->get()->keyBy('id');
        $rows = [];
        foreach (Plan::query()->whereIn('asset_id', $assets->modelKeys())->where('active', true)->get() as $p) {
            $a = $assets[$p->asset_id];
            $rows[] = [...$this->present($p, $a), 'asset' => ['id' => $a->id, 'tag' => $a->tag, 'name' => $a->name, 'kind' => $a->kind]];
        }
        foreach ($assets->where('kind', 'vehicle') as $a) {
            foreach (Fleet::papers($a) as $paper) { // licence disc, roadworthy, insurance (Sprint 41B)
                $rows[] = ['id' => "{$a->id}:{$paper['key']}", 'plan_id' => $paper['key'], 'name' => $paper['label'], 'state' => $paper['state'], 'due_on' => $paper['expires_on'],
                    'due_meter' => null, 'left_days' => $paper['left_days'], 'left_meter' => null, 'paper' => true, 'job_id' => null, 'meter_unit' => null,
                    'asset' => ['id' => $a->id, 'tag' => $a->tag, 'name' => $a->name, 'kind' => $a->kind]];
            }
        }
        $rank = ['overdue' => 0, 'due' => 1, 'ok' => 2];
        usort($rows, fn (array $x, array $y): int => [$rank[$x['state']], $x['left_days'] ?? PHP_INT_MAX, $x['left_meter'] ?? PHP_INT_MAX]
            <=> [$rank[$y['state']], $y['left_days'] ?? PHP_INT_MAX, $y['left_meter'] ?? PHP_INT_MAX]);

        return $rows;
    }

    /** Listener: a job closed. If it was a maintenance job, done records the service; cancelled frees the plan. */
    public function jobClosed(JobClosed $event): void
    {
        $p = Plan::query()->where('company_id', $event->companyId)->where('job_id', $event->jobId)->first();
        if (! $p instanceof Plan) {
            return;
        }
        $a = Asset::query()->findOrFail($p->asset_id);
        if ($event->category === 'done') {
            $this->complete($p, $a, self::today(), $a->meter_reading, $event->jobId, null, null);
        } else {
            $p->fill(['job_id' => null])->save(); // made_for stays: not made again this round by itself
            Event::query()->create(['company_id' => $a->company_id, 'asset_id' => $a->id, 'kind' => 'note', 'happened_on' => self::today(), 'plan_id' => $p->id,
                'job_id' => $event->jobId, 'note' => "{$p->name} job cancelled; still due"]);
        }
    }

    /**
     * The morning run for one workspace: plans whose date window has opened.
     *
     * @param  list<string>  $planIds
     */
    public function runDue(array $planIds): int
    {
        $made = 0;
        foreach (Plan::query()->whereIn('id', $planIds)->get() as $p) {
            $a = Asset::query()->find($p->asset_id);
            if ($a instanceof Asset) {
                $made += $this->check($p, $a) ? 1 : 0;
            }
        }

        return $made;
    }

    /** Re-checks every plan on an asset (status changed: retired assets get no jobs). */
    public function reschedule(string $assetId): void
    {
        $a = Asset::query()->find($assetId);
        if (! $a instanceof Asset) {
            return;
        }
        foreach (Plan::query()->where('asset_id', $a->id)->get() as $p) {
            $this->check($p, $a);
        }
    }

    /**
     * Where a plan stands: ok, due (in its lead window) or overdue, and when or at what reading.
     *
     * @return array{plan_id: string, name: string, state: string, due_on: string|null, due_meter: int|null, left_days: int|null, left_meter: int|null}
     */
    public function state(Plan $p, Asset $a): array
    {
        $today = self::today();
        $leftDays = $p->next_due_on !== null ? (int) $today->diffInDays($p->next_due_on, false) : null;
        $leftMeter = $p->next_due_meter !== null && $a->meter_reading !== null ? $p->next_due_meter - $a->meter_reading : null;
        $overdue = ($leftDays !== null && $leftDays < 0) || ($leftMeter !== null && $leftMeter <= 0);
        $due = ! $overdue && (($leftDays !== null && $leftDays <= $p->lead_days) || ($leftMeter !== null && $leftMeter <= (int) ($p->lead_meter ?? 0)));

        return ['plan_id' => $p->id, 'name' => $p->name, 'state' => $overdue ? 'overdue' : ($due ? 'due' : 'ok'), 'due_on' => $p->next_due_on?->toDateString(),
            'due_meter' => $p->next_due_meter, 'left_days' => $leftDays, 'left_meter' => $leftMeter];
    }

    /** @return array<string, mixed> */
    public function present(Plan $p, Asset $a): array
    {
        return [...$this->state($p, $a), 'id' => $p->id, 'asset_id' => $a->id, 'every_months' => $p->every_months, 'every_meter' => $p->every_meter, 'every' => self::every($p, $a),
            'last_done_on' => $p->last_done_on?->toDateString(), 'last_done_meter' => $p->last_done_meter, 'lead_days' => $p->lead_days, 'lead_meter' => $p->lead_meter,
            'make_job' => $p->make_job, 'owner_id' => $p->owner_id, 'checklist' => $p->checklist, 'job_id' => $p->job_id, 'active' => $p->active, 'meter_unit' => $a->meter_unit];
    }

    /** "every 12 months or 15 000 km, whichever comes first" */
    public static function every(Plan $p, Asset $a): string
    {
        $parts = [];
        if ($p->every_months !== null) {
            $parts[] = $p->every_months === 1 ? 'every month' : "every {$p->every_months} months";
        }
        if ($p->every_meter !== null) {
            $parts[] = ($parts === [] ? 'every ' : '').number_format($p->every_meter, 0, '.', ' ').' '.($a->meter_unit ?? '');
        }

        return implode(' or ', $parts).(count($parts) > 1 ? ', whichever comes first' : '');
    }

    /**
     * Makes the job if the plan is due and none was made this round; keeps the morning schedule current. Returns whether a job was made.
     */
    private function check(Plan $p, Asset $a): bool
    {
        $made = false;
        $round = ($p->next_due_on?->toDateString() ?? '').'|'.($p->next_due_meter ?? '');
        if ($p->active && $p->make_job && $a->status !== 'retired' && $p->job_id === null && $p->made_for !== $round && $this->state($p, $a)['state'] !== 'ok') {
            $this->makeJob($p, $a);
            $made = true;
        }
        $this->schedule($p, $a);

        return $made;
    }

    private function makeJob(Plan $p, Asset $a): void
    {
        $s = $this->state($p, $a);
        $when = array_filter([
            $s['due_on'] !== null ? 'Due '.Carbon::parse($s['due_on'])->format('j M Y') : null,
            $s['due_meter'] !== null ? 'due at '.number_format($s['due_meter'], 0, '.', ' ').' '.$a->meter_unit.($a->meter_reading !== null ? ' (now '.number_format($a->meter_reading, 0, '.', ' ').')' : '') : null,
        ]);
        $what = trim($a->name.($a->make !== null || $a->model !== null ? ' ('.trim(($a->make ?? '').' '.($a->model ?? '')).')' : ''));
        $description = "{$p->name} for {$what}, tag {$a->tag}. ".ucfirst(implode(', ', $when)).'.'
            .($a->location !== null ? "\nWhere: {$a->location}" : '')
            .($p->checklist !== null && trim($p->checklist) !== '' ? "\n\nChecklist:\n- ".implode("\n- ", array_filter(array_map('trim', explode("\n", $p->checklist)))) : '')
            ."\n\nClose this job as done and the service is recorded and the next one worked out.";
        $owner = $p->owner_id ?? $a->holder_id;
        $job = $this->jobs->createFromSource($a->company_id, "{$p->name}: {$a->name}", $description, 'assets', $a->id, "Asset {$a->tag}",
            $owner !== null && $this->people->isAssignable($owner, $a->company_id) ? $owner : null);
        $round = ($p->next_due_on?->toDateString() ?? '').'|'.($p->next_due_meter ?? '');
        $p->fill(['job_id' => $job->id, 'made_for' => $round])->save();
        Event::query()->create(['company_id' => $a->company_id, 'asset_id' => $a->id, 'kind' => 'job_made', 'happened_on' => self::today(), 'plan_id' => $p->id, 'job_id' => $job->id,
            'meter' => $a->meter_reading, 'note' => "{$p->name} job {$job->reference} made", 'by_user' => $this->access->userIdOrNull()]);
        $this->audit->record('assets.job.made', 'job', $job->id, $a->company_id, ['after' => ['asset' => $a->tag, 'plan' => $p->name]]);
    }

    private function complete(Plan $p, Asset $a, Carbon $on, ?int $meter, ?string $jobId, ?int $costMinor, ?string $note): void
    {
        DB::transaction(function () use ($p, $a, $on, $meter, $jobId, $costMinor, $note): void {
            $p->last_done_on = $on;
            $p->last_done_meter = $meter;
            $p->next_due_on = $p->every_months !== null ? $on->copy()->addMonthsNoOverflow($p->every_months) : null;
            $p->next_due_meter = $p->every_meter !== null && $meter !== null ? $meter + $p->every_meter : null;
            $p->job_id = null;
            $p->made_for = null;
            $p->save();
            Event::query()->create(['company_id' => $a->company_id, 'asset_id' => $a->id, 'kind' => 'service', 'happened_on' => $on, 'meter' => $meter, 'cost_minor' => $costMinor,
                'plan_id' => $p->id, 'job_id' => $jobId, 'note' => trim($p->name.($note !== null && trim($note) !== '' ? ': '.trim($note) : '')), 'by_user' => $this->access->userIdOrNull()]);
        });
        $this->audit->record('assets.service.done', 'asset', $a->id, $a->company_id, ['after' => ['plan' => $p->name, 'on' => $on->toDateString(), 'meter' => $meter, 'job_id' => $jobId]]);
        $this->schedule($p, $a);
    }

    /** The next morning this plan needs looking at (date plans only; meter plans are checked on each reading). */
    private function schedule(Plan $p, Asset $a): void
    {
        $on = $p->active && $p->make_job && $a->status !== 'retired' && $p->job_id === null && $p->next_due_on !== null ? $p->next_due_on->copy()->subDays($p->lead_days) : null;
        if ($on === null) {
            Due::query()->where('item_id', $p->id)->delete();

            return;
        }
        $context = $this->tenancy->current() ?? throw new \LogicException('No workspace.');
        Due::query()->updateOrCreate(['item_id' => $p->id], ['group_id' => $context->groupId, 'remind_on' => ($on->lt(self::today()) ? self::today() : $on)->toDateString()]);
    }

    /** @param array<string, mixed> $data */
    private function fill(Plan $p, array $data, Asset $a): void
    {
        foreach (['name', 'every_months', 'every_meter', 'lead_days', 'lead_meter', 'make_job', 'owner_id', 'checklist', 'last_done_on', 'last_done_meter'] as $k) {
            if (array_key_exists($k, $data)) {
                $p->setAttribute($k, is_string($data[$k]) ? (trim($data[$k]) === '' ? null : trim($data[$k])) : $data[$k]);
            }
        }
        if ($p->owner_id !== null && ! $this->people->isAssignable($p->owner_id, $a->company_id)) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Choose someone in this company to look after the jobs.', ['errors' => ['owner_id' => ['Not in this company.']]]);
        }
        // The next one: as given, else from the last one done, else from today and the current reading.
        $p->next_due_on = isset($data['next_due_on']) && is_string($data['next_due_on']) ? Carbon::parse($data['next_due_on'])
            : ($p->every_months !== null ? ($p->last_done_on ?? self::today())->copy()->addMonthsNoOverflow($p->every_months) : null);
        $p->next_due_meter = isset($data['next_due_meter']) && is_int($data['next_due_meter']) ? $data['next_due_meter']
            : ($p->every_meter !== null ? (int) ($p->last_done_meter ?? $a->meter_reading ?? 0) + $p->every_meter : null);
        if ($p->every_meter !== null && $p->lead_meter === null) {
            $p->lead_meter = (int) max(100, round($p->every_meter / 15)); // about a week's driving on a 15 000 km service
        }
    }

    /** @param array<string, mixed> $data */
    private function assertSchedule(array $data, Asset $a): void
    {
        if (($data['every_months'] ?? null) === null && ($data['every_meter'] ?? null) === null) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Say how often: every so many months, or every so many kilometres or hours.', ['errors' => ['every_months' => ['Say how often.']]]);
        }
        if (($data['every_meter'] ?? null) !== null && $a->meter_unit === null) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Give this asset a meter (kilometres or hours) to plan by reading.', ['errors' => ['every_meter' => ['No meter on this asset.']]]);
        }
    }

    private function asset(string $assetId): Asset
    {
        $a = Asset::query()->find($assetId);
        if ($a === null || ! $this->access->canSee($a->company_id)) {
            throw new ProblemException(404, 'not_found', 'Not found', 'That asset isn’t there, or you can’t see it.');
        }

        return $a;
    }

    /** @return array{0: Plan, 1: Asset} */
    private function plan(string $planId): array
    {
        $p = Plan::query()->find($planId);
        $a = $p !== null ? Asset::query()->find($p->asset_id) : null;
        if (! $p instanceof Plan || ! $a instanceof Asset || ! $this->access->canSee($a->company_id)) {
            throw new ProblemException(404, 'not_found', 'Not found', 'That plan isn’t there, or you can’t see it.');
        }

        return [$p, $a];
    }
}
