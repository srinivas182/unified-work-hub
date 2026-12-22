<?php

declare(strict_types=1);

namespace App\Modules\Targets\Listeners;

use App\Modules\Targets\Services\Clocks;
use App\Modules\Work\Events\JobStatusChanged;

final readonly class FollowJobStatus
{
    public function __construct(private Clocks $clocks) {}

    public function handle(JobStatusChanged $event): void
    {
        $this->clocks->statusChanged($event->jobId, $event->from, $event->to, $event->category);
    }
}
