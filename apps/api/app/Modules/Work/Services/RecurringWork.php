<?php

declare(strict_types=1);

namespace App\Modules\Work\Services;

use App\Modules\Identity\Contracts\People;
use App\Modules\Work\Data\JobInput;
use App\Modules\Work\Models\Job;
use App\Modules\Work\Models\RecurringDue;
use App\Modules\Work\Models\RecurringJob;
use App\Modules\Work\Models\TaskTemplate;
use App\Modules\Work\Permissions;
use App\Support\Http\ProblemException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/**
 * Recurring jobs and checklist templates (Sprint 20G, ADR-0042).
 *
 * People who may create jobs in a company keep its templates and recurring
 * jobs; giving the job to someone else needs the assign permission, as when
 * creating a job by hand. Made jobs are system-created (like workflow jobs)
 * and carry where they came from.
 */
final readonly class RecurringWork
{
    public const MAX_TEMPLATES = 100;

    public const MAX_RECURRING = 200;

    public const MAX_TASKS = 50;

    public function __construct(
        private JobAccess $access,
        private JobService $jobs,
        private JobTasks $tasks,
        private People $people,
    ) {}

    /** @return Collection<int, TaskTemplate> */
    public function templates(): Collection
    {
        return TaskTemplate::query()->whereIn('company_id', $this->companies())->orderBy('name')->get();
    }

    /** @param list<array{title: string, due_days: int|null, who?: string|null}> $tasks */
    public function saveTemplate(?string $id, string $companyId, string $name, array $tasks): TaskTemplate
    {
        if ($id === null) {
            $this->assertKeep($companyId);
        }
        $template = $id === null ? new TaskTemplate(['company_id' => $companyId, 'created_by' => $this->access->userId()]) : $this->template($id);
        if ($id === null && TaskTemplate::query()->count() >= self::MAX_TEMPLATES) {
            throw new ProblemException(422, 'too-many', 'Too many checklists', 'Remove some you no longer use first.');
        }
        $template->fill(['name' => $name, 'tasks' => array_values($tasks)])->save();

        return $template;
    }

    public function deleteTemplate(string $id): void
    {
        $this->template($id)->delete();
    }

    /** Adds a template's tasks to a job; returns how many were added. */
    public function applyTemplate(Job $job, string $templateId, bool $checkAccess = true): int
    {
        $template = TaskTemplate::query()->where('company_id', $job->company_id)->find($templateId)
            ?? throw new ProblemException(404, 'not-found', 'Not found', 'That checklist isn’t in this company.');
        $added = 0;
        foreach ($template->tasks as $task) {
            // Days before a start date (negative, Sprint 25D onboarding) fall due today on an ordinary job.
            $due = isset($task['due_days']) ? Carbon::now()->addDays(max(0, (int) $task['due_days']))->setTime(17, 0) : null;
            $this->tasks->add($job, (string) $task['title'], null, $due, ['source_module' => 'work', 'source_id' => $template->id], $checkAccess);
            $added++;
        }

        return $added;
    }

    /** @return Collection<int, RecurringJob> */
    public function recurring(): Collection
    {
        return RecurringJob::query()->whereIn('company_id', $this->companies())->orderBy('next_run_at')->get();
    }

    /** @param array{company_id: string, title: string, description: string|null, job_type_id: string|null, priority: string, owner_id: string|null, template_id: string|null, every: int, unit: string, due_after_days: int|null, starts_on: Carbon, active: bool} $data */
    public function saveRecurring(?string $id, array $data): RecurringJob
    {
        $companyId = $data['company_id'];
        $this->assertKeep($companyId);
        if ($data['owner_id'] !== null) {
            if ($data['owner_id'] !== $this->access->userId()) {
                $this->access->assert(Permissions::JOB_ASSIGN, $companyId, 'You can’t give jobs to other people.');
            }
            if (! $this->people->isAssignable($data['owner_id'], $companyId)) {
                throw new ProblemException(422, 'invalid-owner', 'Can’t give it to that person', 'Choose someone who works in this company.');
            }
        }
        if ($data['template_id'] !== null && ! TaskTemplate::query()->where('company_id', $companyId)->whereKey($data['template_id'])->exists()) {
            throw new ProblemException(422, 'invalid-template', 'Choose a checklist from this company', 'That checklist isn’t in this company.');
        }
        if ($id === null && RecurringJob::query()->count() >= self::MAX_RECURRING) {
            throw new ProblemException(422, 'too-many', 'Too many recurring jobs', 'Remove some you no longer use first.');
        }
        $job = $id === null ? new RecurringJob(['company_id' => $companyId, 'created_by' => $this->access->userId()]) : $this->find($id);
        if ($job->company_id !== $companyId) {
            throw new ProblemException(422, 'company-fixed', 'Can’t move it', 'A recurring job stays in its company. Make a new one in the other company.');
        }
        $first = $data['starts_on']->copy()->setTime(7, 0);
        $job->fill([
            'title' => $data['title'], 'description' => $data['description'], 'job_type_id' => $data['job_type_id'],
            'priority' => $data['priority'], 'owner_id' => $data['owner_id'], 'template_id' => $data['template_id'],
            'every' => $data['every'], 'unit' => $data['unit'], 'due_after_days' => $data['due_after_days'], 'active' => $data['active'],
            'next_run_at' => $first->isPast() ? $job->following($first)->max(now()) : $first,
        ])->save();
        $this->schedule($job);

        return $job;
    }

    public function deleteRecurring(string $id): void
    {
        $job = $this->find($id);
        $this->assertKeep($job->company_id);
        RecurringDue::query()->whereKey($job->id)->delete();
        $job->delete();
    }

    /**
     * Makes the jobs that are due (inside the workspace's context). Each one
     * moves on to its next date, so a missed run never makes a pile.
     *
     * @param  list<string>  $ids
     */
    public function runDue(array $ids): int
    {
        $made = 0;
        foreach (RecurringJob::query()->whereIn('id', $ids)->get() as $recurring) {
            if ($recurring->active && $recurring->next_run_at->lte(now())) {
                $this->make($recurring);
                $made++;
            }
            $this->schedule($recurring);
        }

        return $made;
    }

    private function make(RecurringJob $r): void
    {
        $job = $this->jobs->create($r->company_id, new JobInput(
            title: $r->title,
            description: $r->description,
            priority: $r->priority,
            jobTypeId: $r->job_type_id,
            ownerSet: true,
            ownerId: $r->owner_id,
            dueSet: $r->due_after_days !== null,
            dueAt: $r->due_after_days !== null ? now()->addDays($r->due_after_days)->setTime(17, 0) : null,
        ), system: true, source: ['source_module' => 'work', 'source_id' => $r->id, 'source_label' => 'Recurring: '.$r->title]);
        if ($r->template_id !== null) {
            $this->applyTemplate($job, $r->template_id, false);
        }
        $next = $r->following($r->next_run_at);
        while ($next->lte(now())) {
            $next = $r->following($next);
        }
        $r->forceFill(['last_job_id' => $job->id, 'last_run_at' => now(), 'next_run_at' => $next])->save();
    }

    private function schedule(RecurringJob $r): void
    {
        if (! $r->active) {
            RecurringDue::query()->whereKey($r->id)->delete();

            return;
        }
        RecurringDue::query()->updateOrCreate(['recurring_job_id' => $r->id], ['group_id' => $r->group_id, 'run_at' => $r->next_run_at]);
    }

    private function find(string $id): RecurringJob
    {
        return RecurringJob::query()->whereIn('company_id', $this->companies())->find($id)
            ?? throw new ProblemException(404, 'not-found', 'Not found', 'That recurring job isn’t in a company you can see.');
    }

    private function template(string $id): TaskTemplate
    {
        $template = TaskTemplate::query()->whereIn('company_id', $this->companies())->find($id)
            ?? throw new ProblemException(404, 'not-found', 'Not found', 'That checklist isn’t in a company you can see.');
        $this->assertKeep($template->company_id);

        return $template;
    }

    private function assertKeep(string $companyId): void
    {
        $this->access->assert(Permissions::JOB_CREATE, $companyId, 'You can’t keep recurring jobs or checklists in this company.');
    }

    /** @return list<string> companies where the person may create jobs */
    private function companies(): array
    {
        return $this->access->companiesWhere(Permissions::JOB_CREATE);
    }
}
