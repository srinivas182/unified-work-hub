<?php

declare(strict_types=1);

namespace App\Modules\Work\Services;

use App\Modules\Identity\Contracts\People;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Work\Events\JobTaskDone;
use App\Modules\Work\Models\Job;
use App\Modules\Work\Models\JobTask;
use App\Modules\Work\Models\JobWatcher;
use App\Modules\Work\Notifications\TaskAssignedToYou;
use App\Support\Http\ProblemException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Tasks inside a job (Sprint 20B, ADR-0037): a checklist where each line can
 * have an owner and a due date. People who can change the job manage the
 * list; the person a task is given to can tick it off themselves.
 */
final readonly class JobTasks
{
    public const MAX_PER_JOB = 100;

    public function __construct(
        private JobAccess $access,
        private JobHistory $history,
        private People $people,
        private JobLinks $links,
        private Organisations $organisations,
    ) {}

    /** @return Collection<int, JobTask> */
    public function for(Job $job): Collection
    {
        $this->access->assertView($job);

        return JobTask::query()->where('job_id', $job->id)->orderBy('position')->orderBy('created_at')->get();
    }

    public function find(string $id): JobTask
    {
        $task = JobTask::query()->with('job.type')->find($id);
        if ($task === null || $task->job === null || ! $this->access->canView($task->job)) {
            throw new ProblemException(404, 'not-found', 'Not found', 'This task doesn’t exist or you can’t see it.');
        }

        return $task;
    }

    /**
     * @param  array{source_module?: string, source_id?: string}  $source
     */
    public function add(Job $job, string $title, ?string $ownerId, ?\DateTimeInterface $dueAt, array $source = [], bool $checkAccess = true): JobTask
    {
        if ($checkAccess) {
            $this->access->assertUpdate($job);
        }
        $this->assertOwner($ownerId, $job);
        if (JobTask::query()->where('job_id', $job->id)->count() >= self::MAX_PER_JOB) {
            throw new ProblemException(422, 'too-many-tasks', 'Too many tasks', 'A job can have up to '.self::MAX_PER_JOB.' tasks. Split the work into another job.');
        }
        $me = $this->access->userIdOrNull();
        $task = DB::transaction(function () use ($job, $title, $ownerId, $dueAt, $source, $me): JobTask {
            $task = JobTask::create([
                'company_id' => $job->company_id,
                'job_id' => $job->id,
                'title' => trim($title),
                'owner_id' => $ownerId,
                'due_at' => $dueAt,
                'position' => (int) JobTask::query()->where('job_id', $job->id)->max('position') + 1,
                'created_by' => $me,
                'source_module' => $source['source_module'] ?? null,
                'source_id' => $source['source_id'] ?? null,
            ]);
            if ($ownerId !== null) {
                JobWatcher::query()->firstOrCreate(['job_id' => $job->id, 'user_id' => $ownerId], ['company_id' => $job->company_id]);
            }
            $this->history->add($job, 'task_added', ['task_id' => $task->id, 'title' => $task->title]);

            return $task;
        });
        $this->tellOwner($task, $job, null);

        return $task;
    }

    /**
     * Changes a task. Title, owner and due date need permission to change the
     * job; ticking it off is also open to the person it was given to.
     *
     * @param  array{title?: string, owner_id?: string|null, due_at?: string|null, done?: bool}  $changes
     */
    public function update(JobTask $task, array $changes): JobTask
    {
        $job = $task->job;
        if ($job === null) {
            throw new ProblemException(404, 'not-found', 'Not found', 'This task doesn’t exist or you can’t see it.');
        }
        $me = $this->access->userIdOrNull();
        $onlyTicking = array_keys($changes) === ['done'];
        if (! ($onlyTicking && $task->owner_id !== null && $task->owner_id === $me)) {
            $this->access->assertUpdate($job);
        }
        $before = $task->owner_id;
        $finished = false;
        DB::transaction(function () use ($task, $job, $changes, $me, &$finished): void {
            if (array_key_exists('title', $changes)) {
                $task->title = trim((string) $changes['title']);
            }
            if (array_key_exists('owner_id', $changes)) {
                $this->assertOwner($changes['owner_id'], $job);
                $task->owner_id = $changes['owner_id'];
            }
            if (array_key_exists('due_at', $changes)) {
                $task->due_at = $changes['due_at'] === null ? null : Carbon::parse($changes['due_at']);
            }
            if (array_key_exists('done', $changes) && $changes['done'] !== $task->isDone()) {
                $task->done_at = $changes['done'] ? now() : null;
                $task->done_by = $changes['done'] ? $me : null;
                $finished = (bool) $changes['done'];
                $this->history->add($job, $changes['done'] ? 'task_done' : 'task_reopened', ['task_id' => $task->id, 'title' => $task->title]);
            }
            $task->save();
        });
        if ($finished) {
            event(new JobTaskDone($job->group_id, $job->company_id, $job->id, $task->id));
        }
        if ($task->owner_id !== null && $task->owner_id !== $before) {
            $this->tellOwner($task, $job, $before);
        }

        return $task;
    }

    public function delete(JobTask $task): void
    {
        $job = $task->job;
        if ($job === null) {
            return;
        }
        $this->access->assertUpdate($job);
        DB::transaction(function () use ($task, $job): void {
            $this->history->add($job, 'task_removed', ['title' => $task->title]);
            $task->delete();
        });
    }

    /** @param list<string> $order task ids, top first */
    public function reorder(Job $job, array $order): void
    {
        $this->access->assertUpdate($job);
        $ids = JobTask::query()->where('job_id', $job->id)->pluck('id')->all();
        if (array_diff($order, $ids) !== [] || count(array_unique($order)) !== count($order)) {
            throw new ProblemException(422, 'invalid-order', 'Can’t reorder', 'The list changed while you were moving tasks. Refresh and try again.');
        }
        DB::transaction(function () use ($order): void {
            foreach ($order as $i => $id) {
                JobTask::query()->whereKey($id)->update(['position' => $i + 1]);
            }
        });
    }

    /**
     * Open tasks given to the signed-in person, across the jobs they can see,
     * soonest due first.
     *
     * @return Collection<int, JobTask>
     */
    public function mine(int $limit = 100): Collection
    {
        $me = $this->access->userId();

        return JobTask::query()->with('job.type')
            ->where('owner_id', $me)->whereNull('done_at')
            ->whereIn('job_id', $this->access->visible(Job::query())->select('id'))
            ->orderByRaw('due_at is null')->orderBy('due_at')->orderBy('created_at')
            ->limit($limit)->get();
    }

    private function assertOwner(?string $ownerId, Job $job): void
    {
        if ($ownerId !== null && ! $this->people->isAssignable($ownerId, $job->company_id)) {
            throw new ProblemException(422, 'invalid-owner', 'Can’t give it to that person', 'Choose someone who works in this company.');
        }
    }

    private function tellOwner(JobTask $task, Job $job, ?string $before): void
    {
        $me = $this->access->userIdOrNull();
        if ($task->owner_id === null || $task->owner_id === $me || $task->owner_id === $before) {
            return;
        }
        $by = $me !== null ? ($this->people->names([$me])[$me] ?? 'Someone') : 'An automation';
        $this->people->notify([$task->owner_id], (new TaskAssignedToYou($task->title, $job->reference, $by,
            $this->links->job($job->company_id, $job->id),
            $task->due_at?->setTimezone((string) config('uwh.targets.timezone', 'Africa/Johannesburg'))->format('j M Y, H:i')))
            ->withBrand($this->organisations->mailBrand($job->company_id)));
    }
}
