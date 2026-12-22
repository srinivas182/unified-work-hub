<?php

declare(strict_types=1);

namespace App\Modules\Targets\Listeners;

use App\Modules\Targets\Models\Clock;
use App\Modules\Work\Events\JobTransferred;

/** A moved job keeps its running time targets, now in its new company. */
final readonly class FollowJobTransfer
{
    public function handle(JobTransferred $event): void
    {
        Clock::query()->where('job_id', $event->jobId)->update(['company_id' => $event->toCompanyId]);
    }
}
