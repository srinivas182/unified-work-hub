<?php

declare(strict_types=1);

namespace App\Modules\Leave\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** Someone asked for leave (published event, R4: workflows can start from it). */
final readonly class LeaveRequested
{
    use Dispatchable;

    public function __construct(
        public string $groupId,
        public string $companyId,
        public string $requestId,
        public float $days,
        public string $type,
        public string $person,
        public bool $approvedAlready,
    ) {}
}
