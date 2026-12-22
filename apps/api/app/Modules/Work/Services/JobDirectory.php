<?php

declare(strict_types=1);

namespace App\Modules\Work\Services;

use App\Modules\Work\Contracts\JobBrief;
use App\Modules\Work\Contracts\JobRef;
use App\Modules\Work\Contracts\Jobs;
use App\Modules\Work\Data\JobInput;
use App\Modules\Work\Models\Job;
use App\Modules\Work\Models\JobComment;

/** Work's published Jobs interface (see Contracts\Jobs). */
final readonly class JobDirectory implements Jobs
{
    public function __construct(private JobService $jobs, private JobAccess $access, private JobHistory $history) {}

    public function createFromSource(string $companyId, string $title, ?string $description, string $sourceModule, string $sourceId, string $sourceLabel, ?string $ownerId = null): JobRef
    {
        $job = $this->jobs->create($companyId, new JobInput(
            title: mb_substr($title, 0, 200),
            description: $description,
            ownerSet: $ownerId !== null,
            ownerId: $ownerId,
        ));
        $job->forceFill([
            'source_module' => $sourceModule,
            'source_id' => $sourceId,
            'source_label' => mb_substr($sourceLabel, 0, 300),
        ])->save();

        return $this->ref($job->refresh());
    }

    public function find(string $jobId): ?JobRef
    {
        $job = Job::query()->with('type')->find($jobId);

        return $job !== null && $this->access->canView($job) ? $this->ref($job) : null;
    }

    public function deadlines(\DateTimeInterface $from, \DateTimeInterface $to, ?string $ownerId): array
    {
        $query = $this->access->visible(Job::query())->with('type')->whereNull('archived_at')
            ->whereIn('status_category', ['open', 'active'])->whereBetween('due_at', [$from, $to]);
        if ($ownerId !== null) {
            $query->where('owner_id', $ownerId);
        }

        return array_values($query->orderBy('due_at')->limit(500)->get()->map(fn (Job $j): JobRef => $this->ref($j))->all());
    }

    public function deadlinesOwnedBy(string $userId, \DateTimeInterface $from, \DateTimeInterface $to): array
    {
        return array_values(Job::query()->with('type')->whereNull('archived_at')->where('owner_id', $userId)
            ->whereIn('status_category', ['open', 'active'])->whereBetween('due_at', [$from, $to])
            ->orderBy('due_at')->limit(200)->get()->map(fn (Job $j): JobRef => $this->ref($j))->all());
    }

    public function note(string $jobId, string $type, array $data = [], bool $internal = true): void
    {
        $job = Job::query()->find($jobId);
        if ($job !== null) {
            $this->history->add($job, $type, $data, $internal ? 'internal' : 'everyone');
        }
    }

    public function brief(string $jobId): ?JobBrief
    {
        $job = Job::query()->with('type')->find($jobId);
        if ($job === null) {
            return null;
        }
        $comment = JobComment::query()->where('job_id', $job->id)->whereNull('deleted_at')->latest()->value('body');
        $status = $job->type?->status($job->status);
        $source = $job->getAttribute('source_label');

        return new JobBrief(
            $job->id, $job->company_id, $job->reference, $job->title, (string) ($job->type->key ?? 'job'), $job->status,
            (string) ($status['name'] ?? $job->status), $job->status_category, $job->priority, $job->owner_id,
            $job->created_at?->toIso8601String() ?? now()->toIso8601String(), $job->last_activity_at?->toIso8601String(),
            is_string($comment) ? mb_strimwidth(trim($comment), 0, 160, '…') : null,
            is_string($source) && $source !== '' ? $source : null,
        );
    }

    private function ref(Job $job): JobRef
    {
        $status = $job->type?->status($job->status);

        return new JobRef($job->id, $job->company_id, $job->reference, $job->title, $status['name'] ?? $job->status, $job->status_category,
            $job->due_at?->toIso8601String(), $job->owner_id);
    }
}
