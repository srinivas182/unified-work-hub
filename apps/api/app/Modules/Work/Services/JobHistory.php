<?php

declare(strict_types=1);

namespace App\Modules\Work\Services;

use App\Modules\Work\Broadcasts\JobChanged;
use App\Modules\Work\Models\Job;
use App\Modules\Work\Models\JobActivity;
use Illuminate\Contracts\Auth\Factory as AuthFactory;

/** Writes the lines of a job's history and bumps its "last activity". */
final readonly class JobHistory
{
    public function __construct(private AuthFactory $auth) {}

    /** @param array<string, mixed> $data */
    public function add(Job $job, string $type, array $data = [], string $visibility = 'everyone'): void
    {
        $user = $this->auth->guard()->user();
        $name = $user?->getAttribute('name');

        JobActivity::create([
            'company_id' => $job->company_id,
            'job_id' => $job->id,
            'actor_id' => $user !== null ? (string) $user->getAuthIdentifier() : null,
            'actor_name' => is_string($name) ? $name : null,
            'type' => $type,
            'data' => $data,
            'visibility' => $visibility,
            'occurred_at' => now(),
        ]);
        Job::query()->whereKey($job->id)->update(['last_activity_at' => now()]);
        broadcast(new JobChanged($job->id, $type));
    }
}
