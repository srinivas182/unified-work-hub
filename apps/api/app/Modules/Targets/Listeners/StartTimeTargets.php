<?php

declare(strict_types=1);

namespace App\Modules\Targets\Listeners;

use App\Modules\Targets\Services\Clocks;
use App\Modules\Work\Events\JobCreated;

final readonly class StartTimeTargets
{
    public function __construct(private Clocks $clocks) {}

    public function handle(JobCreated $event): void
    {
        $this->clocks->start($event->jobId);
    }
}
