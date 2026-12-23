<?php

declare(strict_types=1);

namespace App\Modules\Work\Services;

use App\Modules\Work\Http\Presenters\JobPresenter;
use App\Modules\Work\Http\Presenters\TaskPresenter;
use App\Modules\Work\Models\Job;
use App\Modules\Work\Models\JobActivity;
use App\Modules\Work\Models\JobAttachment;
use App\Modules\Work\Models\JobComment;
use App\Modules\Work\Models\JobTask;
use App\Modules\Work\Models\JobWatcher;
use App\Support\Http\ProblemException;
use Illuminate\Contracts\Pagination\CursorPaginator;

/** Reading jobs for screens: one job with its conversation and history, or a page of jobs. */
final readonly class JobReader
{
    public function __construct(
        private JobAccess $access,
        private JobQuery $query,
        private JobSharing $sharing,
        private JobPresenter $presenter,
        private TaskPresenter $tasks,
    ) {}

    public function find(string $id): Job
    {
        $job = Job::query()->with('type')->find($id)
            ?? throw new ProblemException(404, 'not-found', 'Not found', 'This job doesn’t exist or you can’t see it.');
        $this->access->assertView($job);

        return $job;
    }

    /** @return array<string, mixed> */
    public function detail(Job $job): array
    {
        $internal = $this->access->seesInternal($job->company_id);
        $visible = static fn ($q) => $internal ? $q : $q->where('visibility', 'everyone');

        $tasks = JobTask::query()->where('job_id', $job->id)->orderBy('position')->orderBy('created_at')->get();
        $detail = $this->presenter->detail(
            $job,
            $visible(JobComment::query()->where('job_id', $job->id))->orderBy('created_at')->limit(500)->get(),
            $visible(JobAttachment::query()->where('job_id', $job->id)->whereNull('deleted_at'))->orderBy('created_at')->get(),
            $visible(JobActivity::query()->where('job_id', $job->id))->orderByDesc('occurred_at')->limit(100)->get(),
            $this->sharing->guests($job),
            JobWatcher::query()->where('job_id', $job->id)->where('user_id', $this->access->userId())->exists(),
        );
        $detail['tasks'] = $this->tasks->list($tasks);
        $detail['tasks_progress'] = ['done' => $tasks->whereNotNull('done_at')->count(), 'total' => $tasks->count()];
        // Sprint 24A: the project this job is in, or how many jobs it holds (then it is a project with a timeline).
        $parent = $job->parent_id !== null ? Job::query()->find($job->parent_id) : null;
        $detail['project'] = $parent instanceof Job && $this->access->canView($parent) ? ['id' => $parent->id, 'reference' => $parent->reference, 'title' => $parent->title] : null;
        $detail['project_jobs'] = Job::query()->where('parent_id', $job->id)->whereNull('archived_at')->count();
        $detail['milestone'] = $job->milestone;

        return $detail;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return CursorPaginator<int, Job>
     */
    public function page(array $filters, string $sort, int $perPage): CursorPaginator
    {
        $q = Job::withTaskCounts($this->query->build($filters)->with('type'));
        match ($sort) {
            'due' => $q->orderByRaw('due_at is null')->orderBy('due_at')->orderBy('id'),
            'priority' => $q->orderByRaw("array_position(array['urgent','high','normal','low']::varchar[], priority)")->orderBy('id'),
            'created' => $q->orderByDesc('created_at')->orderByDesc('id'),
            default => $q->orderByDesc('last_activity_at')->orderByDesc('id'),
        };

        return $q->cursorPaginate($perPage);
    }

    /**
     * Board: jobs grouped by status (one type) or by category (all types).
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, list<Job>>
     */
    public function board(array $filters, bool $byStatus, int $perColumn = 50): array
    {
        $jobs = Job::withTaskCounts($this->query->build($filters)->with('type'))->orderByRaw('due_at is null')->orderBy('due_at')->limit(1000)->get();
        $columns = [];
        foreach ($jobs as $job) {
            $key = $byStatus ? $job->status : $job->status_category;
            if (count($columns[$key] ?? []) < $perColumn) {
                $columns[$key][] = $job;
            }
        }

        return $columns;
    }
}
