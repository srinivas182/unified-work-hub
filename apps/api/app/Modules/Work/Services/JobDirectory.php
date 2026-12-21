<?php

declare(strict_types=1);

namespace App\Modules\Work\Services;

use App\Modules\Work\Contracts\JobRef;
use App\Modules\Work\Contracts\Jobs;
use App\Modules\Work\Data\JobInput;
use App\Modules\Work\Models\Job;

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

    public function note(string $jobId, string $type, array $data = [], bool $internal = true): void
    {
        $job = Job::query()->find($jobId);
        if ($job !== null) {
            $this->history->add($job, $type, $data, $internal ? 'internal' : 'everyone');
        }
    }

    private function ref(Job $job): JobRef
    {
        $status = $job->type?->status($job->status);

        return new JobRef($job->id, $job->company_id, $job->reference, $job->title, $status['name'] ?? $job->status, $job->status_category);
    }
}
