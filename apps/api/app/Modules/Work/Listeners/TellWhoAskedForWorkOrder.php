<?php

declare(strict_types=1);

namespace App\Modules\Work\Listeners;

use App\Modules\Work\Events\JobClosed;
use App\Modules\Work\Services\WorkBetweenCompanies;

/** A finished or cancelled work order shows on, and is told to, the job that asked for it. */
final readonly class TellWhoAskedForWorkOrder
{
    public function __construct(private WorkBetweenCompanies $work) {}

    public function handle(JobClosed $event): void
    {
        $this->work->workOrderClosed($event->jobId, $event->category);
    }
}
