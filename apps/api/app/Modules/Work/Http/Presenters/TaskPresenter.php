<?php

declare(strict_types=1);

namespace App\Modules\Work\Http\Presenters;

use App\Modules\Identity\Contracts\People;
use App\Modules\Work\Models\JobTask;

final readonly class TaskPresenter
{
    public function __construct(private People $people) {}

    /** @return array<string, mixed> */
    public function one(JobTask $task): array
    {
        return $this->list([$task])[0];
    }

    /**
     * @param  iterable<JobTask>  $tasks
     * @return list<array<string, mixed>>
     */
    public function list(iterable $tasks): array
    {
        $list = [];
        $ids = [];
        foreach ($tasks as $t) {
            $list[] = $t;
            foreach ([$t->owner_id, $t->done_by] as $id) {
                if ($id !== null) {
                    $ids[$id] = true;
                }
            }
        }
        $names = $this->people->names(array_keys($ids));

        return array_map(fn (JobTask $t): array => [
            'id' => $t->id,
            'job_id' => $t->job_id,
            'title' => $t->title,
            'owner' => $t->owner_id === null ? null : ['id' => $t->owner_id, 'name' => $names[$t->owner_id] ?? null],
            'due_at' => $t->due_at?->toIso8601String(),
            'overdue' => $t->due_at !== null && $t->done_at === null && $t->due_at->isPast(),
            'done' => $t->done_at !== null,
            'done_at' => $t->done_at?->toIso8601String(),
            'done_by' => $t->done_by === null ? null : ($names[$t->done_by] ?? null),
            'from_workflow' => $t->source_module === 'workflows',
        ], $list);
    }

    /**
     * Tasks with the job each belongs to (for My work).
     *
     * @param  iterable<JobTask>  $tasks
     * @return list<array<string, mixed>>
     */
    public function withJobs(iterable $tasks): array
    {
        $list = is_array($tasks) ? $tasks : iterator_to_array($tasks, false);
        $rows = $this->list($list);
        foreach ($list as $i => $t) {
            $job = $t->job;
            $rows[$i]['job'] = $job === null ? null : [
                'id' => $job->id,
                'reference' => $job->reference,
                'title' => $job->title,
                'company_id' => $job->company_id,
                'priority' => $job->priority,
            ];
        }

        return array_values($rows);
    }
}
