<?php

declare(strict_types=1);

use App\Modules\Work\Models\Job;
use App\Modules\Work\Services\JobAccess;
use Illuminate\Support\Facades\Broadcast;

// Live updates on a job page: anyone who can see the job.
Broadcast::channel('job.{jobId}', static fn ($user, string $jobId): bool => ($job = Job::query()->find($jobId)) !== null && app(JobAccess::class)->canView($job));
