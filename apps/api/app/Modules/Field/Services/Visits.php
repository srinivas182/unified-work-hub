<?php

declare(strict_types=1);

namespace App\Modules\Field\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Calendar\Contracts\VisitTime;
use App\Modules\Field\Models\Visit;
use App\Modules\Field\Notifications\VisitNews;
use App\Modules\Field\Permissions;
use App\Modules\Identity\Contracts\People;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Work\Contracts\JobRef;
use App\Modules\Work\Contracts\Jobs;
use App\Support\Http\ProblemException;
use App\Support\Modules\ModuleSwitches;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Visits to a site for a job (Sprint 42A, ADR-0118): booking them, giving
 * them to a technician, and what happened on the day. When a job's last
 * open visit is done, the job is done too (a company setting).
 */
final readonly class Visits
{
    public const TZ = 'Africa/Johannesburg';

    public function __construct(
        private FieldAccess $access,
        private Jobs $jobs,
        private People $people,
        private Organisations $organisations,
        private AuditTrail $audit,
        private ModuleSwitches $switches,
        private VisitTime $calendar,
    ) {}

    /** @return list<array<string, mixed>> */
    public function forJob(string $jobId): array
    {
        $job = $this->access->job($jobId);

        return $this->present(Visit::query()->where('job_id', $job->id)->orderByRaw('starts_at is null')->orderBy('starts_at')->get(), [$job->id => $job]);
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    public function add(string $jobId, array $d): array
    {
        $job = $this->access->job($jobId);
        $this->access->assertDispatch($job->companyId);
        if (! $job->isOpen()) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'This job is closed. Open it again to book a visit.', ['errors' => ['job' => ['Closed.']]]);
        }
        $fields = $this->fields($d, $job->companyId);
        $v = Visit::query()->create([...$fields, 'company_id' => $job->companyId, 'job_id' => $job->id, 'status' => 'planned', 'created_by' => $this->access->me()]);
        $this->audit->record('field.visit.booked', 'job', $job->id, $job->companyId, ['after' => ['visit' => $v->id, 'starts_at' => $v->starts_at?->toIso8601String(), 'technician' => $v->technician_id]]);
        $this->onCalendar($v, $job);
        $this->tell($v, $job, null, null);

        return $this->present(collect([$v]), [$job->id => $job])[0];
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    public function update(string $visitId, array $d): array
    {
        $v = $this->access->visit($visitId);
        $this->access->assertDispatch($v->company_id);
        if (! in_array($v->status, Visit::OPEN, true)) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'This visit is finished.', ['errors' => ['visit' => ['Finished.']]]);
        }
        $beforeTech = $v->technician_id;
        $beforeStart = $v->starts_at?->toIso8601String();
        $fields = $this->fields($d, $v->company_id);
        if ($v->status !== 'planned' && ((array_key_exists('technician_id', $fields) && $fields['technician_id'] !== $v->technician_id)
            || (array_key_exists('starts_at', $fields) && $fields['starts_at']?->toIso8601String() !== $beforeStart))) {
            // The technician is on the way or on site, maybe with no signal: moving it now would lose their work.
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'The technician has started this visit. Book another visit instead.', ['errors' => ['visit' => ['Started.']]]);
        }
        $v->fill($fields)->save();
        $job = $this->jobs->findForPlatform([$v->job_id])[$v->job_id] ?? null;
        if ($beforeTech !== $v->technician_id || $beforeStart !== $v->starts_at?->toIso8601String()) {
            $this->audit->record('field.visit.moved', 'job', $v->job_id, $v->company_id, ['before' => ['starts_at' => $beforeStart, 'technician' => $beforeTech],
                'after' => ['starts_at' => $v->starts_at?->toIso8601String(), 'technician' => $v->technician_id]]);
            if ($job instanceof JobRef) {
                $this->onCalendar($v, $job);
                $this->tell($v, $job, $beforeTech, $beforeStart);
            }
        }

        return $this->present(collect([$v]), $job instanceof JobRef ? [$job->id => $job] : [])[0];
    }

    public function remove(string $visitId): void
    {
        $v = $this->access->visit($visitId);
        $this->access->assertDispatch($v->company_id);
        if ($v->status !== 'planned') {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Only a visit nobody has started can be removed.', ['errors' => ['visit' => ['Started.']]]);
        }
        if ($v->calendar_event_id !== null) {
            $this->calendar->cancel($v->calendar_event_id);
        }
        $v->delete();
        $this->audit->record('field.visit.removed', 'job', $v->job_id, $v->company_id, ['before' => ['starts_at' => $v->starts_at?->toIso8601String(), 'technician' => $v->technician_id]]);
    }

    /**
     * The technician (or a dispatcher) moves a visit on: on the way, arrived, done or couldn't be done.
     * `at` is when it happened on the phone, for changes sent later with no signal (Sprint 42C).
     *
     * @return array<string, mixed>
     */
    public function step(string $visitId, string $step, ?string $outcome, ?string $at): array
    {
        $v = $this->access->visit($visitId);
        if ($v->technician_id !== $this->access->me() && ! $this->access->can(Permissions::DISPATCH, $v->company_id)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'This visit isn’t yours.');
        }
        $when = $this->when($at);
        $order = ['planned' => 0, 'on_the_way' => 1, 'on_site' => 2, 'done' => 3, 'not_done' => 3];
        $to = ['on_the_way' => 'on_the_way', 'arrived' => 'on_site', 'done' => 'done', 'not_done' => 'not_done'][$step];
        if ($v->status === $to) {
            return $this->present(collect([$v]), [])[0]; // sent twice: nothing more to do
        }
        if ($order[$v->status] >= $order[$to]) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'This visit has already moved past that.', ['errors' => ['step' => ['Already past.']]]);
        }
        if ($to === 'not_done' && ($outcome === null || mb_strlen(trim($outcome)) < 3)) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Say why it couldn’t be done.', ['errors' => ['outcome' => ['Needed.']]]);
        }
        $v->status = $to;
        if ($to === 'on_the_way') {
            $v->on_way_at = $when;
        } elseif ($to === 'on_site') {
            $v->arrived_at = $when;
        } else {
            $v->arrived_at ??= $when;
            $v->finished_at = $when;
            $v->outcome = $outcome !== null ? mb_substr(trim($outcome), 0, 500) : null;
        }
        $v->save();
        $this->audit->record('field.visit.'.$to, 'job', $v->job_id, $v->company_id, ['after' => ['visit' => $v->id, 'at' => $when->toIso8601String()]]);
        $this->jobs->note($v->job_id, 'field.visit', ['step' => $to, 'outcome' => $v->outcome, 'by' => $this->people->names([$this->access->me()])[$this->access->me()] ?? null]);
        if ($to === 'done' && ($this->switches->settings('field', $v->company_id)['close_job'] ?? true)
            && ! Visit::query()->where('job_id', $v->job_id)->whereIn('status', Visit::OPEN)->exists()) {
            $this->jobs->complete($v->job_id, true);
        }

        return $this->present(collect([$v]), [])[0];
    }

    /**
     * The visits of the signed-in technician for a day, in order.
     *
     * @return list<array<string, mixed>>
     */
    public function mine(string $date): array
    {
        [$from, $to] = self::dayBounds($date);

        return $this->present(Visit::query()->where('technician_id', $this->access->me())
            ->where(fn ($q) => $q->whereBetween('starts_at', [$from, $to])->orWhere(fn ($w) => $w->where('starts_at', '<', $from)->whereIn('status', Visit::OPEN)->where('starts_at', '>=', $from->copy()->subDays(7))))
            ->orderBy('starts_at')->get(), []);
    }

    /** @return array{0: Carbon, 1: Carbon} the day in SA time, as UTC bounds */
    public static function dayBounds(string $date): array
    {
        $from = Carbon::parse($date, self::TZ)->startOfDay();

        return [$from->copy()->utc(), $from->copy()->endOfDay()->utc()];
    }

    /**
     * @param  Collection<int, Visit>  $visits
     * @param  array<string, JobRef>  $jobs
     * @return list<array<string, mixed>>
     */
    public function present(Collection $visits, array $jobs): array
    {
        $missing = array_values(array_diff(array_unique($visits->pluck('job_id')->all()), array_keys($jobs)));
        $jobs = [...$jobs, ...($missing === [] ? [] : $this->jobs->findForPlatform($missing))];
        $names = $this->people->names(array_values(array_unique(array_filter($visits->pluck('technician_id')->all(), 'is_string'))));
        $now = Carbon::now();

        return array_values($visits->map(function (Visit $v) use ($jobs, $names, $now): array {
            $j = $jobs[$v->job_id] ?? null;

            return ['id' => $v->id, 'company_id' => $v->company_id, 'job' => $j instanceof JobRef ? ['id' => $j->id, 'reference' => $j->reference, 'title' => $j->title, 'status' => $j->statusName] : null,
                'technician_id' => $v->technician_id, 'technician' => $v->technician_id !== null ? ($names[$v->technician_id] ?? 'Someone') : null,
                'starts_at' => $v->starts_at?->toIso8601String(), 'ends_at' => $v->endsAt()?->toIso8601String(), 'minutes' => $v->minutes,
                'address' => $v->address, 'area' => $v->area, 'contact_name' => $v->contact_name, 'contact_phone' => $v->contact_phone, 'notes' => $v->notes,
                'status' => $v->status, 'on_way_at' => $v->on_way_at?->toIso8601String(), 'arrived_at' => $v->arrived_at?->toIso8601String(),
                'finished_at' => $v->finished_at?->toIso8601String(), 'outcome' => $v->outcome,
                'late' => $v->status === 'planned' && $v->starts_at !== null && $v->starts_at->lt($now->copy()->subMinutes(15)),
                'maps_url' => $v->address !== null ? 'https://www.google.com/maps/dir/?api=1&destination='.rawurlencode($v->address) : null];
        })->all());
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    private function fields(array $d, string $companyId): array
    {
        $out = [];
        if (array_key_exists('technician_id', $d)) {
            if (is_string($d['technician_id'])) {
                $this->access->assertTechnician($d['technician_id'], $companyId);
            }
            $out['technician_id'] = $d['technician_id'];
        }
        if (array_key_exists('starts_at', $d)) {
            $out['starts_at'] = is_string($d['starts_at']) ? Carbon::parse($d['starts_at'])->utc() : null;
        }
        foreach (['minutes'] as $k) {
            if (array_key_exists($k, $d) && $d[$k] !== null) {
                $out[$k] = (int) $d[$k];
            }
        }
        foreach (['address', 'area', 'contact_name', 'contact_phone', 'notes'] as $k) {
            if (array_key_exists($k, $d)) {
                $out[$k] = is_string($d[$k]) && trim($d[$k]) !== '' ? trim($d[$k]) : null;
            }
        }
        if (! isset($out['area']) && isset($out['address']) && ! array_key_exists('area', $d)) {
            $out['area'] = self::areaOf((string) $out['address']);
        }

        return $out;
    }

    /** "12 Main Rd, Midrand, 1685" → "Midrand": the part before a postcode, or the last part. */
    public static function areaOf(string $address): ?string
    {
        $parts = array_values(array_filter(array_map('trim', explode(',', $address)), fn (string $p): bool => $p !== '' && preg_match('/^\d{4}$/', $p) !== 1));
        $last = $parts === [] ? null : $parts[count($parts) - 1];

        return count($parts) >= 2 ? mb_substr((string) $last, 0, 80) : null;
    }

    private function when(?string $at): Carbon
    {
        $now = Carbon::now();
        if ($at === null) {
            return $now;
        }
        $t = Carbon::parse($at);

        return $t->gt($now->copy()->addMinutes(5)) || $t->lt($now->copy()->subDays(7)) ? $now : $t->utc();
    }

    /** Keeps the technician's calendar (and their Outlook or Google calendar) in step with the visit. */
    private function onCalendar(Visit $v, JobRef $job): void
    {
        if ($v->technician_id !== null && $v->starts_at !== null) {
            $id = $this->calendar->book($v->calendar_event_id, $v->company_id, $v->technician_id, "{$job->reference} {$job->title}", $v->starts_at,
                $v->starts_at->copy()->addMinutes($v->minutes), $v->address, $job->id);
            if ($id !== $v->calendar_event_id) {
                $v->forceFill(['calendar_event_id' => $id])->save();
            }
        } elseif ($v->calendar_event_id !== null) {
            $this->calendar->cancel($v->calendar_event_id);
            $v->forceFill(['calendar_event_id' => null])->save();
        }
    }

    /** Tells the technician about a visit given to them or moved, and the one it was taken from. */
    private function tell(Visit $v, JobRef $job, ?string $beforeTech, ?string $beforeStart): void
    {
        if ($v->starts_at === null || $v->starts_at->lt(Carbon::now())) {
            return;
        }
        $brand = $this->organisations->mailBrand($v->company_id);
        $when = $v->starts_at->copy()->setTimezone(self::TZ)->format('D j M, H:i');
        if ($v->technician_id !== null && $v->technician_id !== $this->access->me()) {
            $kind = $beforeTech === $v->technician_id && $beforeStart !== null ? 'moved' : 'new';
            $this->people->notify([$v->technician_id], (new VisitNews($kind, $job->reference, $job->title, $when, $v->address))->withBrand($brand));
        }
        if ($beforeTech !== null && $beforeTech !== $v->technician_id && $beforeTech !== $this->access->me()) {
            $this->people->notify([$beforeTech], (new VisitNews('taken', $job->reference, $job->title, $when, $v->address))->withBrand($brand));
        }
    }
}
