<?php

declare(strict_types=1);

namespace App\Modules\Work\Http\Presenters;

use App\Modules\Identity\Contracts\People;
use App\Modules\Work\Models\Job;
use App\Modules\Work\Models\JobActivity;
use App\Modules\Work\Models\JobAttachment;
use App\Modules\Work\Models\JobComment;
use App\Modules\Work\Models\JobType;
use App\Modules\Work\Services\JobAccess;
use Illuminate\Support\Collection;

/** API shapes for jobs. Names come from Identity; internal items are never shown to guests. */
final readonly class JobPresenter
{
    public function __construct(private People $people, private JobAccess $access) {}

    /**
     * @param  iterable<Job>  $jobs
     * @return list<array<string, mixed>>
     */
    public function list(iterable $jobs): array
    {
        $list = [];
        $owners = [];
        foreach ($jobs as $job) {
            $list[] = $job;
            if ($job->owner_id !== null) {
                $owners[$job->owner_id] = true;
            }
        }
        $names = $this->people->names(array_keys($owners));

        return array_map(fn (Job $j): array => $this->summary($j, $names), $list);
    }

    /**
     * @param  array<string, string>  $names
     * @return array<string, mixed>
     */
    public function summary(Job $job, array $names = []): array
    {
        $status = $job->type?->status($job->status);

        return [
            'id' => $job->id,
            'reference' => $job->reference,
            'company_id' => $job->company_id,
            'job_type_id' => $job->job_type_id,
            'title' => $job->title,
            'status' => $job->status,
            'status_name' => $status['name'] ?? $job->status,
            'status_category' => $job->status_category,
            'priority' => $job->priority,
            'owner' => $job->owner_id === null ? null : ['id' => $job->owner_id, 'name' => $names[$job->owner_id] ?? null],
            'starts_at' => $job->starts_at?->toIso8601String(),
            'due_at' => $job->due_at?->toIso8601String(),
            'overdue' => $job->due_at !== null && $job->isOpen() && $job->due_at->isPast(),
            'closed_at' => $job->closed_at?->toIso8601String(),
            'last_activity_at' => $job->last_activity_at?->toIso8601String(),
            'archived' => $job->archived_at !== null,
            // Checklist progress, when the list was loaded with task counts.
            'tasks_progress' => array_key_exists('tasks_count', $job->getAttributes()) ? ['done' => (int) $job->getAttribute('tasks_done_count'), 'total' => (int) $job->getAttribute('tasks_count')] : null,
        ];
    }

    /**
     * @param  Collection<int, JobComment>  $comments
     * @param  Collection<int, JobAttachment>  $attachments
     * @param  Collection<int, JobActivity>  $activity
     * @param  list<array{id: string, name: string}>  $guests
     * @return array<string, mixed>
     */
    public function detail(Job $job, Collection $comments, Collection $attachments, Collection $activity, array $guests, bool $watching): array
    {
        $names = $this->people->names(array_values(array_filter([$job->owner_id, $job->created_by])));
        $guestView = $this->access->isGuestIn($job->company_id);

        return [
            ...$this->summary($job, $names),
            'description' => $job->description,
            'custom_fields' => (object) $job->custom_fields,
            'created_by' => $job->created_by === null ? null : ['id' => $job->created_by, 'name' => $names[$job->created_by] ?? null],
            'created_at' => $job->created_at?->toIso8601String(),
            'watching' => $watching,
            'client_id' => $job->client_id,
            // Where the job came from (e.g. an email), so the page can link back.
            'source' => $job->source_module === null ? null : ['module' => $job->source_module, 'id' => $job->source_id, 'label' => $job->source_label],
            'guests' => $guestView ? [] : $guests,
            'can' => [
                'update' => $this->access->canUpdate($job),
                // Title, description and priority: not for guests, who may only move a job along.
                'edit' => ! $guestView && $this->access->canUpdate($job),
                'assign' => ! $guestView && $this->access->can('work.job.assign', $job->company_id),
                'archive' => ! $guestView && $this->access->can('work.job.archive', $job->company_id),
                'share' => ! $guestView && $this->access->can('work.job.share', $job->company_id),
                'comment' => $this->access->can('work.comment.create', $job->company_id),
                'internal' => $this->access->seesInternal($job->company_id),
                'order' => ! $guestView && $this->access->can('work.job.order', $job->company_id),
                'transfer' => ! $guestView && $this->access->can('work.job.transfer', $job->company_id),
            ],
            'comments' => $comments->map(fn (JobComment $c): array => [
                'id' => $c->id,
                'author' => ['id' => $c->author_id, 'name' => $c->author_name],
                'body' => $c->deleted_at === null ? $c->body : null,
                'deleted' => $c->deleted_at !== null,
                'internal' => $c->visibility === 'internal',
                'edited' => $c->edited_at !== null,
                'created_at' => $c->created_at?->toIso8601String(),
            ])->values()->all(),
            'attachments' => $attachments->map(fn (JobAttachment $a): array => [
                'id' => $a->id,
                'name' => $a->name,
                'mime' => $a->mime,
                'size' => $a->size,
                'internal' => $a->visibility === 'internal',
                'uploaded_by' => $a->uploaded_by,
                'created_at' => $a->created_at?->toIso8601String(),
            ])->values()->all(),
            'activity' => $activity->map(fn (JobActivity $e): array => [
                'type' => $e->type,
                'actor' => $e->actor_name,
                'data' => (object) $e->data,
                'occurred_at' => $e->occurred_at->toIso8601String(),
            ])->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function type(JobType $type): array
    {
        return [
            'id' => $type->id,
            'key' => $type->key,
            'name' => $type->name,
            'company_id' => $type->company_id,
            'statuses' => $type->statuses,
            'fields' => $type->fields,
            'default_status' => $type->default_status,
            'is_default' => $type->is_default,
        ];
    }
}
