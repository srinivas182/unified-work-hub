<?php

declare(strict_types=1);

namespace App\Modules\Work\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** A job's priority changed (published domain event), e.g. so its time target can follow. */
final readonly class JobPriorityChanged
{
    use Dispatchable;

    public function __construct(public string $groupId, public string $companyId, public string $jobId, public string $from, public string $to) {}
}
