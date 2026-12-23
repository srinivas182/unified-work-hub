<?php

declare(strict_types=1);

namespace App\Modules\Time\Services;

use App\Modules\Approvals\Contracts\ApprovalRequests;
use App\Modules\Approvals\Events\ApprovalDecided;
use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Contracts\People;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Time\Events\TimesheetApproved;
use App\Modules\Time\Models\TimeEntry;
use App\Modules\Time\Models\TimeSheet;
use App\Modules\Time\Notifications\TimeNews;
use App\Modules\Time\Permissions;
use App\Modules\Work\Contracts\JobRef;
use App\Modules\Work\Contracts\Jobs;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Timesheets (Sprint 24B, ADR-0055): a timer on the phone or web, a weekly
 * grid, and sending the week for approval. Weeks run Monday to Sunday in
 * South African time. A sent week is locked until it's sent back.
 */
final readonly class Timesheets
{
    public const TZ = 'Africa/Johannesburg';

    /** A timer running longer than this is probably forgotten: we ask when you stopped. */
    public const LONG_MINUTES = 600;

    public function __construct(
        private TimeAccess $access,
        private Jobs $jobs,
        private People $people,
        private ApprovalRequests $approvals,
        private Organisations $organisations,
        private AuditTrail $audit,
        private TenantContextManager $tenancy,
        private Rates $rates,
        private Costing $costing,
    ) {}

    public static function weekStart(string|Carbon|null $day = null): Carbon
    {
        $d = $day instanceof Carbon ? $day->copy()->setTimezone(self::TZ) : Carbon::parse($day ?? 'now', self::TZ);

        return $d->startOfWeek(Carbon::MONDAY)->startOfDay();
    }

    public static function today(): Carbon
    {
        return Carbon::now(self::TZ)->startOfDay();
    }

    /**
     * My week in a company: rows per job, minutes per day, the sheet's status and the running timer.
     *
     * @return array<string, mixed>
     */
    public function week(string $companyId, ?string $day): array
    {
        $this->access->assertLog($companyId);

        return $this->weekFor($companyId, $this->access->userId(), self::weekStart($day));
    }

    /** @return array<string, mixed> */
    private function weekFor(string $companyId, string $userId, Carbon $start, bool $mine = true): array
    {
        $end = $start->copy()->addDays(6);
        $entries = TimeEntry::query()->where('company_id', $companyId)->where('user_id', $userId)
            ->whereBetween('worked_on', [$start->toDateString(), $end->toDateString()])->orderBy('created_at')->get();
        $sheet = $this->sheet($companyId, $userId, $start);
        $jobIds = $entries->pluck('job_id')->filter()->unique()->values()->all();

        $suggested = [];
        if ($mine) {
            $last = TimeEntry::query()->where('company_id', $companyId)->where('user_id', $userId)->whereNotNull('job_id')
                ->whereBetween('worked_on', [$start->copy()->subDays(7)->toDateString(), $start->copy()->subDay()->toDateString()])
                ->distinct()->pluck('job_id')->map(fn ($id): string => (string) $id)->all();
            $suggested = array_values(array_diff($last, $jobIds));
        }
        $refs = $this->refs(array_merge($jobIds, $suggested));

        $rows = [];
        foreach ($entries->groupBy(fn (TimeEntry $e): string => $e->job_id ?? '') as $jobId => $group) {
            $days = array_fill(0, 7, 0);
            foreach ($group as $e) {
                $days[(int) $start->diffInDays($e->worked_on->copy()->shiftTimezone(self::TZ), true)] += $this->minutesOf($e);
            }
            $rows[] = [
                'job' => $jobId === '' ? null : $this->jobArray($refs[$jobId] ?? null, (string) $jobId),
                'billable' => $group->contains(fn (TimeEntry $e): bool => $e->billable),
                'days' => $days,
                'total' => array_sum($days),
                'notes' => $group->pluck('note')->filter()->unique()->values()->all(),
                'entries' => $group->map(fn (TimeEntry $e): array => $this->entryArray($e))->values()->all(),
            ];
        }
        usort($rows, fn (array $a, array $b): int => ($a['job'] === null) <=> ($b['job'] === null) ?: strcmp((string) ($a['job']['reference'] ?? ''), (string) ($b['job']['reference'] ?? '')));

        $states = $this->costing->states(array_values(array_map('strval', $jobIds)));
        foreach ($rows as $i => $r) {
            $rows[$i]['budget'] = $r['job'] !== null ? ($states[$r['job']['id']] ?? null) : null;
        }
        $totals = array_fill(0, 7, 0);
        foreach ($rows as $r) {
            foreach ($r['days'] as $i => $m) {
                $totals[$i] += $m;
            }
        }

        return [
            'company_id' => $companyId,
            'week_start' => $start->toDateString(),
            'today' => self::today()->toDateString(),
            'sheet' => ['status' => $sheet->status ?? TimeSheet::OPEN, 'submitted_at' => $sheet?->submitted_at?->toIso8601String(),
                'decided_at' => $sheet?->decided_at?->toIso8601String(), 'approval_request_id' => $sheet?->approval_request_id],
            'rows' => $rows,
            'totals' => $totals,
            'total' => array_sum($totals),
            'suggested' => array_values(array_filter(array_map(fn (string $id): ?array => isset($refs[$id]) ? $this->jobArray($refs[$id], $id) : null, $suggested))),
            'running' => $mine ? $this->running() : null,
            'locked' => $sheet?->locked() ?? false,
        ];
    }

    /**
     * Sets one grid cell: the minutes on a job (or general time) on a day. Replaces what was logged there.
     *
     * @return array<string, mixed>
     */
    public function setCell(string $companyId, string $date, ?string $jobId, int $minutes): array
    {
        $this->access->assertLog($companyId);
        $me = $this->access->userId();
        $day = $this->day($date);
        $job = $this->job($jobId, $companyId);
        $this->assertOpen($companyId, $me, $day);
        if ($minutes < 0 || $minutes > 1440) {
            throw $this->invalid('minutes', 'Hours in a day must be between 0 and 24.');
        }

        DB::transaction(function () use ($companyId, $me, $day, $jobId, $job, $minutes): void {
            $existing = TimeEntry::query()->where('company_id', $companyId)->where('user_id', $me)->where('worked_on', $day->toDateString())
                ->where(fn ($q) => $jobId === null ? $q->whereNull('job_id') : $q->where('job_id', $jobId))->lockForUpdate()->get();
            if ($existing->contains(fn (TimeEntry $e): bool => $e->invoice_id !== null)) {
                throw new ProblemException(409, 'invoiced', 'Already invoiced', 'Time on this day is on an invoice. Remove it from the draft invoice first.');
            }
            if ($existing->contains(fn (TimeEntry $e): bool => $e->running())) {
                throw new ProblemException(409, 'timer_running', 'The timer is running', 'Stop the timer on this job first, then change the hours.');
            }
            $other = (int) TimeEntry::query()->where('company_id', $companyId)->where('user_id', $me)->where('worked_on', $day->toDateString())
                ->whereNotIn('id', $existing->pluck('id'))->sum('minutes');
            if ($other + $minutes > 1440) {
                throw $this->invalid('minutes', 'That would be more than 24 hours on '.$day->format('l j F').'.');
            }
            $billable = $existing->isNotEmpty() ? $existing->contains(fn (TimeEntry $e): bool => $e->billable) : ($job?->clientId !== null);
            $note = mb_substr($existing->pluck('note')->filter()->unique()->implode('; '), 0, 500);
            TimeEntry::query()->whereIn('id', $existing->pluck('id'))->delete();
            if ($minutes > 0) {
                TimeEntry::query()->create(['company_id' => $companyId, 'user_id' => $me, 'job_id' => $jobId, 'client_id' => $job?->clientId,
                    'worked_on' => $day->toDateString(), 'minutes' => $minutes, 'billable' => $billable, 'note' => $note === '' ? null : $note, 'source' => 'grid'] + $this->rateFields($companyId, $me));
            }
        });
        $this->checkBudget($jobId);

        return $this->week($companyId, $day->toDateString());
    }

    /**
     * Marks a row (a job in a week) billable or not.
     *
     * @return array<string, mixed>
     */
    public function setBillable(string $companyId, string $week, ?string $jobId, bool $billable): array
    {
        $this->access->assertLog($companyId);
        $me = $this->access->userId();
        $start = self::weekStart($week);
        $this->assertOpen($companyId, $me, $start);
        TimeEntry::query()->where('company_id', $companyId)->where('user_id', $me)
            ->whereBetween('worked_on', [$start->toDateString(), $start->copy()->addDays(6)->toDateString()])
            ->where(fn ($q) => $jobId === null ? $q->whereNull('job_id') : $q->where('job_id', $jobId))->whereNull('invoice_id')->update(['billable' => $billable, 'updated_at' => Carbon::now()]);

        return $this->week($companyId, $start->toDateString());
    }

    /**
     * Adds time from the phone: minutes on a job on a day, with a note.
     *
     * @return array<string, mixed>
     */
    public function add(string $companyId, string $date, ?string $jobId, int $minutes, ?string $note, ?bool $billable): array
    {
        $this->access->assertLog($companyId);
        $me = $this->access->userId();
        $day = $this->day($date);
        $job = $this->job($jobId, $companyId);
        $this->assertOpen($companyId, $me, $day);
        if ($minutes < 1 || $minutes > 1440) {
            throw $this->invalid('minutes', 'Enter between 1 minute and 24 hours.');
        }
        $used = (int) TimeEntry::query()->where('company_id', $companyId)->where('user_id', $me)->where('worked_on', $day->toDateString())->sum('minutes');
        if ($used + $minutes > 1440) {
            throw $this->invalid('minutes', 'That would be more than 24 hours on '.$day->format('l j F').'.');
        }
        $e = TimeEntry::query()->create(['company_id' => $companyId, 'user_id' => $me, 'job_id' => $jobId, 'client_id' => $job?->clientId,
            'worked_on' => $day->toDateString(), 'minutes' => $minutes, 'billable' => $billable ?? ($job?->clientId !== null), 'note' => $this->note($note), 'source' => 'phone'] + $this->rateFields($companyId, $me));
        $this->checkBudget($jobId);

        return $this->entryArray($e);
    }

    /**
     * Changes an entry of mine (its note, minutes, billable, job).
     *
     * @param  array{minutes?: int, note?: string|null, billable?: bool}  $changes
     * @return array<string, mixed>
     */
    public function update(string $entryId, array $changes): array
    {
        $e = $this->mine($entryId);
        $this->assertOpen($e->company_id, $e->user_id, $e->worked_on->copy()->shiftTimezone(self::TZ));
        if (array_key_exists('minutes', $changes) || array_key_exists('billable', $changes)) {
            $this->assertNotInvoiced($e);
        }
        if (array_key_exists('minutes', $changes)) {
            if ($e->running()) {
                throw new ProblemException(409, 'timer_running', 'The timer is running', 'Stop the timer first, then change the time.');
            }
            if ($changes['minutes'] < 1 || $changes['minutes'] > 1440) {
                throw $this->invalid('minutes', 'Enter between 1 minute and 24 hours.');
            }
            $e->minutes = $changes['minutes'];
        }
        if (array_key_exists('note', $changes)) {
            $e->note = $this->note($changes['note']);
        }
        if (array_key_exists('billable', $changes)) {
            $e->billable = $changes['billable'];
        }
        $e->save();
        $this->checkBudget($e->job_id);

        return $this->entryArray($e);
    }

    public function delete(string $entryId): void
    {
        $e = $this->mine($entryId);
        $this->assertNotInvoiced($e);
        $this->assertOpen($e->company_id, $e->user_id, $e->worked_on->copy()->shiftTimezone(self::TZ));
        $e->delete();
    }

    /**
     * Starts a timer (stopping any other one first; that one is returned so the screen can say so).
     *
     * @return array{running: array<string, mixed>|null, stopped: array<string, mixed>|null}
     */
    public function start(string $companyId, ?string $jobId, ?string $note): array
    {
        $this->access->assertLog($companyId);
        $me = $this->access->userId();
        $job = $this->job($jobId, $companyId);
        $now = Carbon::now();
        $this->assertOpen($companyId, $me, self::today());
        $stopped = null;
        $current = $this->runningEntry();
        if ($current !== null) {
            if ($this->elapsed($current, $now) > self::LONG_MINUTES) {
                throw new ProblemException(409, 'long_timer', 'Is the other timer still going?',
                    'Your timer has been running since '.$current->started_at?->setTimezone(self::TZ)->format('D j M, H:i').'. Say when you stopped first.');
            }
            $stopped = $this->stopEntry($current, $now);
        }
        try {
            $e = TimeEntry::query()->create(['company_id' => $companyId, 'user_id' => $me, 'job_id' => $jobId, 'client_id' => $job?->clientId,
                'worked_on' => self::today()->toDateString(), 'minutes' => 0, 'started_at' => $now, 'billable' => $job?->clientId !== null,
                'note' => $this->note($note), 'source' => 'timer'] + $this->rateFields($companyId, $me));
        } catch (UniqueConstraintViolationException) {
            throw new ProblemException(409, 'timer_running', 'A timer is already running', 'Stop your other timer first.');
        }

        return ['running' => $this->running($e), 'stopped' => $stopped];
    }

    /**
     * Stops my timer, now or at the time I say (for a forgotten timer).
     *
     * @return array<string, mixed>
     */
    public function stop(?Carbon $at, ?string $note): array
    {
        $e = $this->runningEntry() ?? throw new ProblemException(409, 'no_timer', 'No timer running', 'There’s no timer running.');
        $at ??= Carbon::now();
        if ($at->lt($e->started_at ?? $at) || $at->gt(Carbon::now()->addMinute())) {
            throw $this->invalid('ended_at', 'Pick a time between when the timer started and now.');
        }
        if ($note !== null) {
            $e->note = $this->note($note);
        }

        return $this->stopEntry($e, $at);
    }

    /** @return array<string, mixed>|null */
    public function running(?TimeEntry $e = null): ?array
    {
        $e ??= $this->runningEntry();
        if ($e === null) {
            return null;
        }
        $ref = $e->job_id !== null ? $this->jobs->find($e->job_id) : null;
        $elapsed = $this->elapsed($e, Carbon::now());

        return ['id' => $e->id, 'company_id' => $e->company_id, 'job' => $e->job_id !== null ? $this->jobArray($ref, $e->job_id) : null,
            'started_at' => $e->started_at?->toIso8601String(), 'elapsed_minutes' => $elapsed, 'long' => $elapsed > self::LONG_MINUTES,
            'note' => $e->note, 'billable' => $e->billable];
    }

    /**
     * Sends my week for approval. Locked until it's approved or sent back.
     *
     * @return array<string, mixed>
     */
    public function submit(string $companyId, string $week): array
    {
        $this->access->assertLog($companyId);
        $me = $this->access->userId();
        $start = self::weekStart($week);
        $data = $this->weekFor($companyId, $me, $start);
        if ($data['locked'] === true) {
            throw new ProblemException(409, 'locked', 'Already sent', 'This week was already sent for approval.');
        }
        if ($data['total'] === 0) {
            throw new ProblemException(422, 'empty', 'Nothing to send', 'Log some time this week before sending it.');
        }
        $running = $this->runningEntry();
        if ($running !== null && $running->company_id === $companyId && $start->equalTo(self::weekStart())) {
            throw new ProblemException(409, 'timer_running', 'The timer is running', 'Stop your timer before sending the week.');
        }
        $name = $this->people->names([$me])[$me] ?? 'Someone';
        $total = (int) $data['total'];
        $lines = array_map(fn (array $r): string => ($r['job'] !== null ? "{$r['job']['reference']} {$r['job']['title']}" : 'General time').': '.self::hours((int) $r['total']).($r['billable'] ? ' (billable)' : ''), $data['rows']);
        $sheet = $this->sheet($companyId, $me, $start) ?? new TimeSheet(['company_id' => $companyId, 'user_id' => $me, 'week_start' => $start->toDateString()]);
        $sheet->fill(['status' => TimeSheet::SUBMITTED, 'total_minutes' => $total, 'submitted_at' => Carbon::now(), 'decided_at' => null])->save();
        $requestId = $this->approvals->askFor($companyId, 'timesheet', "Timesheet: {$name}, week of ".$start->format('j M').' ('.self::hours($total).')', null,
            mb_substr(implode("\n", $lines), 0, 1000), null, $me, 'time', $sheet->id);
        $sheet->forceFill(['approval_request_id' => $requestId])->save();
        $this->audit->record('time.week.submitted', 'time_sheet', $sheet->id, $companyId, ['after' => ['week_start' => $start->toDateString(), 'total_minutes' => $total]]);

        return $this->weekFor($companyId, $me, $start);
    }

    /** The answer from Approvals: approved or sent back. */
    public function decided(ApprovalDecided $event): void
    {
        if ($event->sourceModule !== 'time' || $event->sourceId === null) {
            return;
        }
        $companies = $this->tenancy->run(new TenantContext($event->groupId), fn (): array => $this->organisations->companyIds());
        $this->tenancy->run(new TenantContext($event->groupId, $companies), function () use ($event): void {
            $sheet = TimeSheet::query()->find($event->sourceId);
            if (! $sheet instanceof TimeSheet || $sheet->approval_request_id !== $event->requestId || $sheet->status !== TimeSheet::SUBMITTED) {
                return;
            }
            $status = $event->status === 'approved' ? TimeSheet::APPROVED : TimeSheet::RETURNED;
            $sheet->forceFill(['status' => $status, 'decided_at' => Carbon::now()])->save();
            $this->audit->record('time.week.'.$status, 'time_sheet', $sheet->id, $sheet->company_id, ['after' => ['status' => $status]]);
            if ($status === TimeSheet::APPROVED) {
                TimesheetApproved::dispatch($event->groupId, $sheet->company_id, $sheet->id, $sheet->user_id, $sheet->week_start->toDateString(), $sheet->total_minutes);
            }
            if ($event->status !== 'cancelled') {
                $this->people->notify([$sheet->user_id], (new TimeNews($status, $sheet->week_start->format('j M'), $this->webUrl($sheet->company_id, '/time?week='.$sheet->week_start->toDateString())))
                    ->withBrand($this->organisations->mailBrand($sheet->company_id)));
            }
        });
    }

    /**
     * The team's week: everyone who can log time here, with hours per day and where their week is.
     *
     * @return array<string, mixed>
     */
    public function team(string $companyId, ?string $week): array
    {
        $this->access->assertTeam($companyId);
        $start = self::weekStart($week);
        $end = $start->copy()->addDays(6);
        $people = $this->people->assignable($companyId);
        $byUser = TimeEntry::query()->where('company_id', $companyId)->whereBetween('worked_on', [$start->toDateString(), $end->toDateString()])->get()->groupBy('user_id');
        $sheets = TimeSheet::query()->where('company_id', $companyId)->where('week_start', $start->toDateString())->get()->keyBy('user_id');
        $ids = array_values(array_unique(array_merge(array_map(fn ($p): string => (string) $p['id'], $people), $byUser->keys()->map(fn ($k): string => (string) $k)->all())));
        $names = $this->people->names($ids);
        $rows = [];
        foreach ($ids as $id) {
            $days = array_fill(0, 7, 0);
            $billable = 0;
            foreach ($byUser->get($id, new Collection) as $e) {
                /** @var TimeEntry $e */
                $m = $this->minutesOf($e);
                $days[(int) $start->diffInDays($e->worked_on->copy()->shiftTimezone(self::TZ), true)] += $m;
                $billable += $e->billable ? $m : 0;
            }
            $sheet = $sheets->get($id);
            $rows[] = ['user' => ['id' => $id, 'name' => $names[$id] ?? 'Someone'], 'days' => $days, 'total' => array_sum($days), 'billable' => $billable,
                'status' => $sheet instanceof TimeSheet ? $sheet->status : TimeSheet::OPEN,
                'approval_request_id' => $sheet instanceof TimeSheet ? $sheet->approval_request_id : null];
        }
        usort($rows, fn (array $a, array $b): int => strcmp($a['user']['name'], $b['user']['name']));

        return ['company_id' => $companyId, 'week_start' => $start->toDateString(), 'today' => self::today()->toDateString(), 'people' => $rows];
    }

    /**
     * Reminds people who haven't sent their week.
     *
     * @param  list<string>  $userIds
     */
    public function remind(string $companyId, string $week, array $userIds): int
    {
        $this->access->assertTeam($companyId);
        $start = self::weekStart($week);
        $allowed = array_map(fn ($p): string => (string) $p['id'], $this->people->assignable($companyId));
        $sent = TimeSheet::query()->where('company_id', $companyId)->where('week_start', $start->toDateString())
            ->whereIn('status', [TimeSheet::SUBMITTED, TimeSheet::APPROVED])->pluck('user_id')->map(fn ($u): string => (string) $u)->all();
        $to = array_values(array_diff(array_intersect($userIds, $allowed), $sent));
        if ($to !== []) {
            $this->people->notify($to, (new TimeNews('reminder', $start->format('j M'), $this->webUrl($companyId, '/time?week='.$start->toDateString())))
                ->withBrand($this->organisations->mailBrand($companyId)));
            $this->audit->record('time.week.reminded', 'time_sheet', null, $companyId, ['after' => ['week_start' => $start->toDateString(), 'people' => count($to)]]);
        }

        return count($to);
    }

    /**
     * Time on a job: total, billable and by person (people who can't see the team see only their own).
     *
     * @return array<string, mixed>
     */
    public function forJob(string $jobId): array
    {
        $ref = $this->jobs->find($jobId) ?? throw new ProblemException(404, 'not_found', 'Not found', 'That job isn’t available.');
        $this->access->assertLog($ref->companyId);
        $me = $this->access->userId();
        $team = $this->access->can(Permissions::TEAM, $ref->companyId);
        $entries = TimeEntry::query()->where('job_id', $jobId)->when(! $team, fn ($q) => $q->where('user_id', $me))->get();
        $names = $this->people->names(array_values($entries->pluck('user_id')->unique()->map(fn ($u): string => (string) $u)->all()));
        $people = $entries->groupBy('user_id')->map(fn (Collection $g, string $u): array => ['user' => ['id' => $u, 'name' => $names[$u] ?? 'Someone'],
            'minutes' => $g->sum(fn (TimeEntry $e): int => $this->minutesOf($e))])->sortByDesc('minutes')->values()->all();
        $running = $this->runningEntry();

        return ['job_id' => $jobId, 'total' => $entries->sum(fn (TimeEntry $e): int => $this->minutesOf($e)),
            'billable' => $entries->where('billable', true)->sum(fn (TimeEntry $e): int => $this->minutesOf($e)),
            'people' => $people, 'everyone' => $team,
            'running_here' => $running !== null && $running->job_id === $jobId ? $this->running($running) : null,
            'running_elsewhere' => $running !== null && $running->job_id !== $jobId];
    }

    public static function hours(int $minutes): string
    {
        $h = intdiv($minutes, 60);
        $m = $minutes % 60;

        return $m === 0 ? "{$h}h" : ($h === 0 ? "{$m}m" : "{$h}h {$m}m");
    }

    // --- helpers ---

    /** @return array{cost_rate_minor: int|null, bill_rate_minor: int|null} */
    private function rateFields(string $companyId, string $userId): array
    {
        $r = $this->rates->for($companyId, $userId);

        return ['cost_rate_minor' => $r['cost'], 'bill_rate_minor' => $r['bill']];
    }

    private function checkBudget(?string $jobId): void
    {
        if ($jobId !== null) {
            $this->costing->check($jobId);
        }
    }

    private function runningEntry(): ?TimeEntry
    {
        // Across the companies I work in (a unique index keeps it to one per person).
        return TimeEntry::query()->where('user_id', $this->access->userId())->whereNotNull('started_at')->whereNull('ended_at')->first();
    }

    /** @return array<string, mixed> */
    private function stopEntry(TimeEntry $e, Carbon $at): array
    {
        $e->ended_at = $at;
        $e->minutes = max(1, $this->elapsed($e, $at));
        $e->worked_on = $e->started_at?->copy()->setTimezone(self::TZ)->startOfDay() ?? self::today();
        $e->save();
        $this->checkBudget($e->job_id);

        return $this->entryArray($e);
    }

    private function elapsed(TimeEntry $e, Carbon $to): int
    {
        return $e->started_at === null ? 0 : (int) floor($e->started_at->diffInSeconds($to, true) / 60);
    }

    private function minutesOf(TimeEntry $e): int
    {
        return $e->running() ? $this->elapsed($e, Carbon::now()) : $e->minutes;
    }

    private function assertNotInvoiced(TimeEntry $e): void
    {
        if ($e->invoice_id !== null) {
            throw new ProblemException(409, 'invoiced', 'Already invoiced', 'This time is on an invoice. Remove it from the draft invoice first.');
        }
    }

    private function sheet(string $companyId, string $userId, Carbon $start): ?TimeSheet
    {
        return TimeSheet::query()->where('company_id', $companyId)->where('user_id', $userId)->where('week_start', $start->toDateString())->first();
    }

    private function assertOpen(string $companyId, string $userId, Carbon $day): void
    {
        if ($this->sheet($companyId, $userId, self::weekStart($day))?->locked() === true) {
            throw new ProblemException(409, 'locked', 'This week was sent', 'This week was sent for approval. Ask for it to be sent back to change it.');
        }
    }

    private function day(string $date): Carbon
    {
        try {
            $d = Carbon::createFromFormat('Y-m-d', $date, self::TZ);
        } catch (\Throwable) {
            $d = null;
        }
        if (! $d instanceof Carbon) {
            throw $this->invalid('date', 'Pick a day.');
        }
        $d = $d->startOfDay();
        if ($d->gt(self::today())) {
            throw $this->invalid('date', 'You can’t log time for a day that hasn’t happened yet.');
        }
        if ($d->lt(self::today()->subDays(366))) {
            throw $this->invalid('date', 'That day is more than a year ago.');
        }

        return $d;
    }

    private function job(?string $jobId, string $companyId): ?JobRef
    {
        if ($jobId === null) {
            return null;
        }
        $ref = $this->jobs->find($jobId);
        if ($ref === null || $ref->companyId !== $companyId) {
            throw $this->invalid('job_id', 'Pick a job in this company.');
        }

        return $ref;
    }

    private function mine(string $entryId): TimeEntry
    {
        $e = TimeEntry::query()->find($entryId);
        if (! $e instanceof TimeEntry || $e->user_id !== $this->access->userId()) {
            throw new ProblemException(404, 'not_found', 'Not found', 'That time entry isn’t available.');
        }

        return $e;
    }

    private function note(?string $note): ?string
    {
        $n = trim((string) $note);

        return $n === '' ? null : mb_substr($n, 0, 500);
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, JobRef>
     */
    private function refs(array $ids): array
    {
        return $this->jobs->findMany(array_values(array_unique($ids)));
    }

    /** @return array{id: string, reference: string, title: string, client: bool, open: bool} */
    private function jobArray(?JobRef $ref, string $id): array
    {
        return ['id' => $id, 'reference' => $ref->reference ?? 'Job', 'title' => $ref->title ?? 'A job you can’t see any more', 'client' => $ref?->clientId !== null, 'open' => $ref?->isOpen() ?? false];
    }

    /** @return array<string, mixed> */
    private function entryArray(TimeEntry $e): array
    {
        return ['id' => $e->id, 'job_id' => $e->job_id, 'worked_on' => $e->worked_on->toDateString(), 'minutes' => $this->minutesOf($e),
            'started_at' => $e->started_at?->toIso8601String(), 'ended_at' => $e->ended_at?->toIso8601String(), 'running' => $e->running(),
            'billable' => $e->billable, 'note' => $e->note, 'source' => $e->source];
    }

    private function invalid(string $field, string $message): ProblemException
    {
        return new ProblemException(422, 'validation', 'Some details need fixing', $message, ['errors' => [$field => [$message]]]);
    }

    private function webUrl(string $companyId, string $path): string
    {
        $host = $this->organisations->companyHost($companyId) ?? $this->organisations->currentGroup()->primaryHost ?? '';
        $port = config('uwh.web.port');

        return (string) config('uwh.web.scheme', 'https').'://'.$host.(is_numeric($port) ? ':'.$port : '').$path;
    }
}
