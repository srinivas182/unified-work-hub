<?php

declare(strict_types=1);

namespace App\Modules\Targets\Services;

use App\Modules\Identity\Contracts\People;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Targets\Contracts\TargetOverrides;
use App\Modules\Targets\Events\TimeTargetMissed;
use App\Modules\Targets\Models\Check;
use App\Modules\Targets\Models\Clock;
use App\Modules\Targets\Models\TargetRule;
use App\Modules\Targets\Notifications\TimeTargetAlert;
use App\Modules\Work\Contracts\JobBrief;
use App\Modules\Work\Contracts\Jobs;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

/**
 * Starts, pauses, stops and checks time target clocks.
 *
 * - "resolve" runs until the job is done or cancelled; "respond" until the job
 *   first leaves the status it started in (someone picked it up).
 * - The clock pauses in the rule's pause statuses (e.g. waiting for the client).
 * - At remind_at % the owner gets a reminder, at warn_at % a warning, at 100 %
 *   the chain's first step with the summary, then each further step once the
 *   job has been over time for its `after_minutes` of working time.
 */
final readonly class Clocks
{
    public function __construct(
        private WorkingClock $time,
        private Jobs $jobs,
        private People $people,
        private Recipients $recipients,
        private Summary $summary,
        private TargetLinks $links,
        private Organisations $organisations,
    ) {}

    /** The rule for a job: company before group, then type and priority matches before "any". */
    public function ruleFor(string $companyId, string $typeKey, string $priority): ?TargetRule
    {
        return TargetRule::query()->where('active', true)
            ->where(fn ($q) => $q->where('company_id', $companyId)->orWhereNull('company_id'))
            ->where(fn ($q) => $q->where('job_type', $typeKey)->orWhereNull('job_type'))
            ->where(fn ($q) => $q->where('priority', $priority)->orWhereNull('priority'))
            ->get()
            ->sortByDesc(fn (TargetRule $r): int => ($r->company_id !== null ? 4 : 0) + ($r->job_type !== null ? 2 : 0) + ($r->priority !== null ? 1 : 0))
            ->first();
    }

    /**
     * A support contract (or another module) can set this job's minutes (Sprint 28C).
     *
     * @return array{respond: int|null, resolve: int|null}|null
     */
    private function override(string $jobId): ?array
    {
        foreach (app()->tagged('uwh.target-overrides') as $source) {
            if ($source instanceof TargetOverrides && ($minutes = $source->minutesFor($jobId)) !== null) {
                return $minutes;
            }
        }

        return null;
    }

    public function start(string $jobId): void
    {
        $job = $this->jobs->brief($jobId);
        if ($job === null || ! in_array($job->statusCategory, ['open', 'active'], true)) {
            return;
        }
        $rule = $this->ruleFor($job->companyId, $job->typeKey, $job->priority);
        if ($rule === null) {
            return;
        }
        $now = CarbonImmutable::now();
        $paused = in_array($job->status, $rule->pause_statuses, true);
        $override = $this->override($jobId);
        foreach (['respond' => $override['respond'] ?? $rule->respond_minutes, 'resolve' => $override['resolve'] ?? $rule->resolve_minutes] as $kind => $minutes) {
            if ($minutes === null || $minutes < 1) {
                continue;
            }
            $clock = Clock::query()->firstOrCreate(['job_id' => $job->id, 'kind' => $kind], [
                'company_id' => $job->companyId,
                'rule_id' => $rule->id,
                'target_minutes' => $minutes,
                'running_since' => $paused ? null : $now,
                'escalation' => $rule->escalation,
                'remind_at' => $rule->remind_at,
                'warn_at' => $rule->warn_at,
            ]);
            $this->plan($clock);
        }
    }

    /**
     * Priority changed: running clocks move to the rule for the new priority, keeping the
     * time already used (a job made urgent after 1 hour has 3 of its 4 hours left). Jobs with
     * no clock yet get one if a rule now applies.
     */
    public function priorityChanged(string $jobId): void
    {
        $job = $this->jobs->brief($jobId);
        if ($job === null) {
            return;
        }
        $clocks = Clock::query()->where('job_id', $jobId)->whereNull('stopped_at')->get();
        if ($clocks->isEmpty() && ! Clock::query()->where('job_id', $jobId)->exists()) {
            $this->start($jobId);

            return;
        }
        $rule = $this->ruleFor($job->companyId, $job->typeKey, $job->priority);
        foreach ($clocks as $clock) {
            $minutes = $rule === null ? null : ($clock->kind === 'respond' ? $rule->respond_minutes : $rule->resolve_minutes);
            if ($rule === null || $minutes === null) {
                $clock->fill(['used_minutes' => $this->used($clock), 'running_since' => null, 'stopped_at' => now(), 'outcome' => null])->save();
                $this->unplan($clock);

                continue;
            }
            $clock->fill(['rule_id' => $rule->id, 'target_minutes' => $minutes, 'escalation' => $rule->escalation, 'remind_at' => $rule->remind_at, 'warn_at' => $rule->warn_at])->save();
            $this->plan($clock);
        }
    }

    /** Follows the job through its statuses. */
    public function statusChanged(string $jobId, string $from, string $to, string $category): void
    {
        if (in_array($category, ['open', 'active'], true)) {
            $this->reopen($jobId);
        }
        $clocks = Clock::query()->where('job_id', $jobId)->whereNull('stopped_at')->get();
        if ($clocks->isEmpty()) {
            return;
        }
        $ruleId = $clocks->first()->rule_id ?? null;
        $pause = $ruleId !== null ? (TargetRule::query()->find($ruleId)->pause_statuses ?? []) : [];
        foreach ($clocks as $clock) {
            $finished = in_array($category, ['done', 'cancelled'], true) || ($clock->kind === 'respond' && $from !== $to);
            if ($finished) {
                $this->stop($clock);
            } elseif (in_array($to, $pause, true)) {
                $this->pause($clock);
            } else {
                $this->resume($clock);
            }
        }
    }

    public function used(Clock $clock, ?CarbonImmutable $at = null): int
    {
        return $clock->used_minutes + ($clock->running_since !== null
            ? $this->time->minutesBetween($clock->company_id, $clock->running_since, $at ?? CarbonImmutable::now())
            : 0);
    }

    /** Sends whatever is due now and plans the next look. */
    public function check(Clock $clock): void
    {
        if ($clock->stopped_at !== null || $clock->running_since === null) {
            $this->unplan($clock);

            return;
        }
        $job = $this->jobs->brief($clock->job_id);
        if ($job === null) {
            $this->stop($clock);

            return;
        }
        $used = $this->used($clock);
        $pct = intdiv($used * 100, max(1, $clock->target_minutes));
        $now = now();
        $due = $this->dueText($clock);

        if ($clock->kind === 'resolve' && $clock->reminded_at === null && $pct >= $clock->remind_at && $used < $clock->target_minutes) {
            $this->tell($this->recipients->resolve([['kind' => 'owner']], $job->companyId, $job->ownerId), 'reminder', $job, $due, []);
            $clock->reminded_at = $now;
        }
        if ($clock->warned_at === null && $pct >= $clock->warn_at && $used < $clock->target_minutes) {
            $this->tell($this->recipients->resolve([['kind' => 'owner'], ['kind' => 'role', 'role' => 'supervisor']], $job->companyId, $job->ownerId), 'warning', $job, $due, []);
            $clock->warned_at = $now;
            $clock->reminded_at ??= $now;
        }
        if ($used >= $clock->target_minutes) {
            $clock->missed_at ??= $now;
            $clock->reminded_at ??= $now;
            $clock->warned_at ??= $now;
            $this->escalate($clock, $job, $used);
        }
        $clock->save();
        $this->plan($clock);
    }

    public function dueText(Clock $clock): ?string
    {
        return $clock->due_at?->setTimezone((string) config('uwh.targets.timezone'))->format('D j M \a\t H:i');
    }

    private function escalate(Clock $clock, JobBrief $job, int $used): void
    {
        $over = $used - $clock->target_minutes;
        $told = 0;
        foreach ($clock->escalation as $i => $step) {
            if ($i < $clock->escalation_level) {
                $told += count($this->recipients->resolve($step['to'], $job->companyId, $job->ownerId));

                continue;
            }
            if ($over < (int) $step['after_minutes']) {
                break;
            }
            $to = $this->recipients->resolve($step['to'], $job->companyId, $job->ownerId);
            if ($to === [] && $i === 0) {
                $to = $this->people->withRole('group_owner', null);
            }
            $this->tell($to, 'escalation', $job, null, $this->summary->lines($job, $clock->kind, $clock->target_minutes, $used, $told));
            $told += count($to);
            $clock->escalation_level = $i + 1;
            $this->jobs->note($job->id, 'time_target_escalated', [
                'kind' => $clock->kind, 'level' => $i + 1, 'over_minutes' => $over, 'to' => array_values($this->people->names($to)),
            ], internal: true);
            TimeTargetMissed::dispatch($clock->group_id, $clock->company_id, $clock->job_id, $clock->kind, $i + 1);
        }
    }

    /**
     * @param  list<string>  $to
     * @param  list<string>  $summary
     */
    private function tell(array $to, string $stage, JobBrief $job, ?string $due, array $summary): void
    {
        if ($to === []) {
            return;
        }
        $this->people->notify($to, (new TimeTargetAlert($stage, $job->reference, $job->title, $due, $summary, $this->links->job($job->companyId, $job->id)))
            ->withBrand($this->organisations->mailBrand($job->companyId)));
    }

    private function stop(Clock $clock): void
    {
        $used = $this->used($clock);
        $clock->fill([
            'used_minutes' => $used,
            'running_since' => null,
            'stopped_at' => CarbonImmutable::now(),
            'outcome' => $used <= $clock->target_minutes ? 'met' : 'missed',
        ])->save();
        $this->unplan($clock);
    }

    /**
     * A finished job was opened again (moved back from Fixed or Done): its fix clock carries on
     * from the time already used, so the badge stops saying "on time" for work that isn't done.
     * The reply clock stays stopped: the client already had their reply.
     */
    private function reopen(string $jobId): void
    {
        $clock = Clock::query()->where('job_id', $jobId)->where('kind', 'resolve')->whereNotNull('stopped_at')->first();
        if ($clock instanceof Clock) {
            $clock->fill(['stopped_at' => null, 'outcome' => null, 'running_since' => null, 'due_at' => null])->save();
        }
    }

    private function pause(Clock $clock): void
    {
        if ($clock->running_since === null) {
            return;
        }
        $clock->fill(['used_minutes' => $this->used($clock), 'running_since' => null, 'due_at' => null])->save();
        $this->unplan($clock);
    }

    private function resume(Clock $clock): void
    {
        if ($clock->running_since !== null) {
            return;
        }
        $clock->fill(['running_since' => CarbonImmutable::now()])->save();
        $this->plan($clock);
    }

    /** Projects the due time and the next moment something has to happen. */
    private function plan(Clock $clock): void
    {
        if ($clock->running_since === null || $clock->stopped_at !== null) {
            $this->unplan($clock);

            return;
        }
        $now = CarbonImmutable::now();
        $used = $this->used($clock, $now);
        $left = $clock->target_minutes - $used;
        // Once over time, the due time stays where it was (it's in the past).
        if ($left > 0 || $clock->due_at === null) {
            $clock->due_at = Carbon::instance($this->time->addMinutes($clock->company_id, $now, max(0, $left)));
            $clock->save();
        }

        $marks = [];
        if ($clock->kind === 'resolve' && $clock->reminded_at === null) {
            $marks[] = intdiv($clock->target_minutes * $clock->remind_at, 100);
        }
        if ($clock->warned_at === null) {
            $marks[] = intdiv($clock->target_minutes * $clock->warn_at, 100);
        }
        foreach ($clock->escalation as $i => $step) {
            if ($i >= $clock->escalation_level) {
                $marks[] = $clock->target_minutes + (int) $step['after_minutes'];
            }
        }
        $next = array_filter($marks, fn (int $m): bool => $m > $used);
        $due = array_filter($marks, fn (int $m): bool => $m <= $used);
        if ($due !== []) {
            $at = $now;
        } elseif ($next !== []) {
            $at = CarbonImmutable::instance($this->time->addMinutes($clock->company_id, $now, min($next) - $used));
        } else {
            $this->unplan($clock);

            return;
        }
        Check::query()->updateOrCreate(['clock_id' => $clock->id], ['group_id' => $clock->group_id, 'check_at' => $at]);
    }

    private function unplan(Clock $clock): void
    {
        Check::query()->whereKey($clock->id)->delete();
    }
}
