<?php

declare(strict_types=1);

namespace App\Modules\Targets\Listeners;

use App\Modules\Targets\Services\Clocks;
use App\Modules\Work\Events\JobPriorityChanged;

final readonly class FollowJobPriority
{
    public function __construct(private Clocks $clocks) {}

    public function handle(JobPriorityChanged $event): void
    {
        $this->clocks->priorityChanged($event->jobId);
    }
}
