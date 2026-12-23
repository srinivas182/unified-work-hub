<?php

declare(strict_types=1);

namespace App\Modules\Work\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Contracts\People;
use App\Modules\Work\Data\JobInput;
use App\Modules\Work\Models\Job;
use App\Modules\Work\Models\JobDependency;
use App\Modules\Work\Models\JobTask;
use App\Modules\Work\Permissions;
use App\Support\Http\ProblemException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Project timelines (Sprint 24A, ADR-0054). A project is a job with jobs
 * inside it (one level). Jobs can wait for others (finish-to-start, with a
 * lag in days). Moving a job pushes the jobs waiting for it later, never
 * earlier, and says which moved so it can be undone. The critical path and
 * spare days come from the plan as scheduled. A saved baseline shows what
 * slipped.
 */
final readonly class Timeline
{
    private const TZ = 'Africa/Johannesburg';

    public function __construct(
        private JobAccess $access,
        private JobService $jobs,
        private JobReader $reader,
        private JobHistory $history,
        private People $people,
        private AuditTrail $audit,
    ) {}

    /**
     * Projects in a company: jobs that have jobs inside them, with their span and progress.
     *
     * @return list<array<string, mixed>>
     */
    public function projects(string $companyId): array
    {
        if (! $this->access->can(Permissions::JOB_VIEW, $companyId) && ! $this->access->can(Permissions::JOB_VIEW_OWN, $companyId)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t see this company’s jobs.');
        }
        $parents = $this->access->visible(Job::query())->where('company_id', $companyId)->whereNull('archived_at')
            ->whereIn('id', Job::query()->select('parent_id')->whereNotNull('parent_id'))->orderBy('title')->get();
        $children = Job::query()->whereIn('parent_id', $parents->modelKeys())->whereNull('archived_at')->get()->groupBy('parent_id');
        $today = Carbon::now(self::TZ)->startOfDay();

        return array_values($parents->map(function (Job $p) use ($children, $today): array {
            /** @var Collection<int, Job> $kids */
            $kids = $children->get($p->id) ?? collect();
            $done = $kids->whereIn('status_category', ['done', 'cancelled'])->count();
            $start = $kids->pluck('starts_at')->filter()->min();
            $end = $kids->pluck('due_at')->filter()->max();

            return ['id' => $p->id, 'reference' => $p->reference, 'title' => $p->title, 'status_category' => $p->status_category,
                'starts_at' => $start?->toIso8601String(), 'due_at' => $end?->toIso8601String(), 'jobs' => $kids->count(), 'done' => $done,
                'late' => $kids->contains(fn (Job $j): bool => $j->isOpen() && $j->due_at !== null && $j->due_at->lt($today))];
        })->all());
    }

    /** @return array<string, mixed> */
    public function show(string $projectId): array
    {
        $project = $this->reader->find($projectId);
        $this->access->assertView($project);
        $jobs = $this->access->visible(Job::query())->where('parent_id', $project->id)->whereNull('archived_at')
            ->orderByRaw('starts_at nulls last')->orderBy('number')->get();
        $deps = JobDependency::query()->whereIn('job_id', $jobs->modelKeys())->whereIn('depends_on_id', $jobs->modelKeys())->get();
        $slack = self::slack($jobs, $deps);
        $names = $this->people->names(array_values(array_filter(array_unique($jobs->pluck('owner_id')->all()))));
        $tasks = JobTask::query()->whereIn('job_id', $jobs->modelKeys())->selectRaw('job_id, count(*) as total, count(done_at) as done')->groupBy('job_id')->get()->keyBy('job_id');
        $today = Carbon::now(self::TZ)->startOfDay();
        $baseline = $project->baseline['jobs'] ?? [];
        $canEdit = $this->access->canUpdate($project);

        return [
            'project' => ['id' => $project->id, 'company_id' => $project->company_id, 'reference' => $project->reference, 'title' => $project->title,
                'baseline_saved_at' => $project->baseline['saved_at'] ?? null, 'baseline_by' => $project->baseline['by'] ?? null],
            'jobs' => array_values($jobs->map(function (Job $j) use ($slack, $names, $tasks, $today, $baseline): array {
                $b = $baseline[$j->id] ?? null;
                $slipped = $b !== null && $b['due_at'] !== null && $j->due_at !== null ? (int) Carbon::parse($b['due_at'])->startOfDay()->diffInDays($j->due_at->copy()->startOfDay(), false) : null;
                $t = $tasks->get($j->id);

                return [
                    'id' => $j->id, 'reference' => $j->reference, 'title' => $j->title, 'status_category' => $j->status_category, 'milestone' => $j->milestone,
                    'owner' => $j->owner_id !== null ? ($names[$j->owner_id] ?? null) : null,
                    'starts_at' => $j->starts_at?->toIso8601String(), 'due_at' => $j->due_at?->toIso8601String(),
                    'tasks' => ['total' => (int) ($t->total ?? 0), 'done' => (int) ($t->done ?? 0)],
                    'critical' => isset($slack[$j->id]) && $slack[$j->id] <= 0, 'slack_days' => $slack[$j->id] ?? null,
                    'late' => $j->isOpen() && $j->due_at !== null && $j->due_at->lt($today),
                    'baseline' => $b, 'slipped_days' => $slipped, 'can_edit' => $this->access->canUpdate($j),
                ];
            })->all()),
            'dependencies' => array_values($deps->map(fn (JobDependency $d): array => ['id' => $d->id, 'from' => $d->depends_on_id, 'to' => $d->job_id, 'lag_days' => $d->lag_days])->all()),
            'can_edit' => $canEdit,
        ];
    }

    /**
     * Moves a job (drag or resize). Jobs waiting for it are pushed later if
     * they'd now start too early; the answer lists everything that moved.
     *
     * @return array{moved: list<array<string, mixed>>, timeline: array<string, mixed>}
     */
    public function move(string $jobId, ?Carbon $startsAt, ?Carbon $dueAt, bool $cascade): array
    {
        $job = $this->reader->find($jobId);
        $this->access->assertUpdate($job);
        if ($startsAt !== null && $dueAt !== null && $dueAt->lt($startsAt)) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'The end can’t be before the start.', ['errors' => ['due_at' => ['The end can’t be before the start.']]]);
        }
        $moved = [];
        DB::transaction(function () use ($job, $startsAt, $dueAt, $cascade, &$moved): void {
            $moved[] = $this->setDates($job, $startsAt, $job->milestone ? $startsAt ?? $dueAt : $dueAt);
            if ($cascade) {
                $this->push($job, $moved, 0);
            }
        });
        $moved = array_values(array_filter($moved));
        if (count($moved) > 1) {
            $this->audit->record('work.timeline.shifted', 'job', $job->id, $job->company_id, ['after' => ['moved' => array_column($moved, 'reference')]]);
        }
        $project = $job->parent_id ?? $job->id;

        return ['moved' => $moved, 'timeline' => $this->show($project)];
    }

    /**
     * Makes a job wait for another one in the same project.
     *
     * @return array{moved: list<array<string, mixed>>, timeline: array<string, mixed>}
     */
    public function link(string $jobId, string $dependsOnId, int $lagDays): array
    {
        $job = $this->reader->find($jobId);
        $before = $this->reader->find($dependsOnId);
        $this->access->assertUpdate($job);
        $this->access->assertView($before);
        if ($job->id === $before->id || $job->parent_id === null || $job->parent_id !== $before->parent_id) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Both jobs must be in the same project.', ['errors' => ['depends_on_id' => ['Pick a job in the same project.']]]);
        }
        if ($this->reaches($job->id, $before->id)) {
            throw new ProblemException(422, 'loop', 'That would go round in circles', "{$before->reference} already waits for {$job->reference}, so {$job->reference} can’t wait for it too.");
        }
        $moved = [];
        DB::transaction(function () use ($job, $before, $lagDays, &$moved): void {
            JobDependency::query()->updateOrCreate(['job_id' => $job->id, 'depends_on_id' => $before->id],
                ['company_id' => $job->company_id, 'lag_days' => $lagDays, 'created_by' => $this->access->userId(), 'created_at' => Carbon::now()]);
            $this->history->add($job, 'updated', ['fields' => ['waits_for']]);
            $this->push($before, $moved, 0);
        });
        $this->audit->record('work.timeline.linked', 'job', $job->id, $job->company_id, ['after' => ['waits_for' => $before->reference, 'lag_days' => $lagDays]]);

        return ['moved' => array_values(array_filter($moved)), 'timeline' => $this->show((string) $job->parent_id)];
    }

    /** @return array<string, mixed> */
    public function unlink(string $dependencyId): array
    {
        $dep = JobDependency::query()->find($dependencyId) ?? throw new ProblemException(404, 'not-found', 'Not found', 'That link isn’t there any more.');
        $job = $this->reader->find($dep->job_id);
        $this->access->assertUpdate($job);
        $dep->delete();
        $this->audit->record('work.timeline.unlinked', 'job', $job->id, $job->company_id);

        return $this->show((string) $job->parent_id);
    }

    /**
     * Puts a job into a project (or takes it out with null). Projects are one level deep.
     *
     * @return array<string, mixed>
     */
    public function setProject(string $jobId, ?string $projectId, ?bool $milestone): array
    {
        $job = $this->reader->find($jobId);
        $this->access->assertUpdate($job);
        if ($projectId !== null) {
            $project = $this->reader->find($projectId);
            $this->access->assertUpdate($project);
            if ($project->id === $job->id || $project->company_id !== $job->company_id || $project->parent_id !== null
                || Job::query()->where('parent_id', $job->id)->exists()) {
                throw new ProblemException(422, 'validation', 'Some details need fixing', 'Pick a project in the same company. Projects can’t go inside other projects.',
                    ['errors' => ['project_id' => ['Pick a project in the same company.']]]);
            }
        }
        if ($job->parent_id !== $projectId) {
            JobDependency::query()->where('job_id', $job->id)->orWhere('depends_on_id', $job->id)->delete();
        }
        $job->parent_id = $projectId;
        if ($milestone !== null) {
            $job->milestone = $milestone;
            if ($milestone && $job->due_at !== null) {
                $job->starts_at = $job->due_at;
            }
        }
        $job->save();
        $this->history->add($job, 'updated', ['fields' => ['project']]);

        return $this->show($projectId ?? $job->id);
    }

    /**
     * Saves today's plan to compare against later.
     *
     * @return array<string, mixed>
     */
    public function saveBaseline(string $projectId): array
    {
        $project = $this->reader->find($projectId);
        $this->access->assertUpdate($project);
        $jobs = Job::query()->where('parent_id', $project->id)->whereNull('archived_at')->get();
        $me = $this->access->userId();
        $project->baseline = ['saved_at' => Carbon::now()->toIso8601String(), 'by' => $this->people->names([$me])[$me] ?? 'Someone',
            'jobs' => $jobs->mapWithKeys(fn (Job $j): array => [$j->id => ['starts_at' => $j->starts_at?->toIso8601String(), 'due_at' => $j->due_at?->toIso8601String()]])->all()];
        $project->save();
        $this->audit->record('work.timeline.baseline', 'job', $project->id, $project->company_id);

        return $this->show($project->id);
    }

    /**
     * Spare days per dated job: how far it could slip before the project ends later.
     *
     * @param  Collection<int, Job>  $jobs
     * @param  Collection<int, JobDependency>  $deps
     * @return array<string, int>
     */
    public static function slack(Collection $jobs, Collection $deps): array
    {
        $dated = $jobs->filter(fn (Job $j): bool => $j->starts_at !== null && $j->due_at !== null && $j->isOpen())->keyBy('id');
        if ($dated->isEmpty()) {
            return [];
        }
        $day = fn (Carbon $c): int => (int) floor($c->copy()->setTimezone(self::TZ)->startOfDay()->getTimestamp() / 86400);
        $end = (int) $dated->map(fn (Job $j): int => $day($j->due_at ?? Carbon::now()))->max();
        $successors = [];
        foreach ($deps as $d) {
            if ($dated->has($d->job_id) && $dated->has($d->depends_on_id)) {
                $successors[$d->depends_on_id][] = [$d->job_id, $d->lag_days];
            }
        }
        $latestFinish = [];
        $visit = function (string $id) use (&$visit, &$latestFinish, $successors, $dated, $day, $end): int {
            if (isset($latestFinish[$id])) {
                return $latestFinish[$id];
            }
            $latestFinish[$id] = $end; // guards loops
            $lf = $end;
            foreach ($successors[$id] ?? [] as [$next, $lag]) {
                $n = $dated[$next];
                $nextStart = $visit($next) - ($day($n->due_at ?? Carbon::now()) - $day($n->starts_at ?? Carbon::now()));
                $lf = min($lf, $nextStart - $lag - 1);
            }

            $latestFinish[$id] = $lf;

            return $lf;
        };
        $out = [];
        foreach ($dated as $id => $j) {
            $out[$id] = $visit($id) - $day($j->due_at ?? Carbon::now());
        }

        return $out;
    }

    /**
     * @return array{id: string, reference: string, from: array{starts_at: string|null, due_at: string|null}, to: array{starts_at: string|null, due_at: string|null}}|null
     */
    private function setDates(Job $job, ?Carbon $startsAt, ?Carbon $dueAt): ?array
    {
        $from = ['starts_at' => $job->starts_at?->toIso8601String(), 'due_at' => $job->due_at?->toIso8601String()];
        if ($from['starts_at'] === $startsAt?->toIso8601String() && $from['due_at'] === $dueAt?->toIso8601String()) {
            return null;
        }
        $this->jobs->update($job, new JobInput(startsSet: true, startsAt: $startsAt, dueSet: true, dueAt: $dueAt));
        $job->refresh();

        return ['id' => $job->id, 'reference' => $job->reference, 'from' => $from, 'to' => ['starts_at' => $job->starts_at?->toIso8601String(), 'due_at' => $job->due_at?->toIso8601String()]];
    }

    /** @param list<array<string, mixed>|null> $moved */
    private function push(Job $job, array &$moved, int $depth): void
    {
        if ($depth > 50 || $job->due_at === null) {
            return;
        }
        foreach (JobDependency::query()->where('depends_on_id', $job->id)->get() as $dep) {
            $next = Job::query()->find($dep->job_id);
            if (! $next instanceof Job || $next->starts_at === null || ! $next->isOpen()) {
                continue;
            }
            $earliest = $job->due_at->copy()->setTimezone(self::TZ)->startOfDay()->addDays($dep->lag_days + 1);
            $start = $next->starts_at->copy()->setTimezone(self::TZ)->startOfDay();
            if ($start->gte($earliest)) {
                continue;
            }
            if (! $this->access->canUpdate($next)) {
                throw new ProblemException(409, 'blocked', 'Can’t move a job waiting for this', "{$next->reference} waits for {$job->reference}, and you can’t change it. Ask its owner.");
            }
            $shift = (int) $start->diffInDays($earliest);
            $moved[] = $this->setDates($next, $next->starts_at->copy()->addDays($shift), $next->due_at?->copy()->addDays($shift));
            $this->push($next, $moved, $depth + 1);
        }
    }

    /** Would making $start wait for $target go round in circles? (True if $target already waits, directly or not, for $start.) */
    private function reaches(string $start, string $target): bool
    {
        // $start would wait for $target; a loop exists if $target already waits (directly or not) for $start.
        $seen = [];
        $stack = [$target];
        while ($stack !== []) {
            $id = array_pop($stack);
            if ($id === $start) {
                return true;
            }
            if (isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            foreach (JobDependency::query()->where('job_id', $id)->pluck('depends_on_id') as $up) {
                $stack[] = (string) $up;
            }
        }

        return false;
    }
}
