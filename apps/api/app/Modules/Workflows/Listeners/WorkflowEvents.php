<?php

declare(strict_types=1);

namespace App\Modules\Workflows\Listeners;

use App\Modules\Approvals\Events\ApprovalDecided;
use App\Modules\Work\Events\JobClosed;
use App\Modules\Work\Events\JobCreated;
use App\Modules\Work\Events\JobPriorityChanged;
use App\Modules\Work\Events\JobStatusChanged;
use App\Modules\Work\Events\JobTaskDone;
use App\Modules\Workflows\Services\Runner;

/** Domain events in, workflow runs started or moved on. */
final readonly class WorkflowEvents
{
    public function __construct(private Runner $runner) {}

    public function created(JobCreated $e): void
    {
        $this->runner->trigger('job.created', $e->groupId, $e->companyId, $e->jobId, []);
    }

    public function statusChanged(JobStatusChanged $e): void
    {
        $this->runner->trigger('job.status_changed', $e->groupId, $e->companyId, $e->jobId, ['from' => $e->from, 'to' => $e->to, 'category' => $e->category]);
    }

    public function priorityChanged(JobPriorityChanged $e): void
    {
        $this->runner->trigger('job.priority_changed', $e->groupId, $e->companyId, $e->jobId, ['from' => $e->from, 'to' => $e->to]);
    }

    /** Runs from before Sprint 20B wait for a whole job made as a task. */
    public function closed(JobClosed $e): void
    {
        $this->runner->resume($e->groupId, 'task', $e->jobId, 'done');
    }

    /** A task on a job's checklist was ticked off. */
    public function taskDone(JobTaskDone $e): void
    {
        $this->runner->resume($e->groupId, 'task', $e->taskId, 'done');
    }

    public function approval(ApprovalDecided $e): void
    {
        if ($e->sourceModule === 'workflows') {
            $this->runner->resume($e->groupId, 'approval', $e->requestId, $e->status === 'approved' ? 'approved' : 'rejected');
        }
    }
}
