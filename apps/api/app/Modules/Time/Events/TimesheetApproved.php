<?php

declare(strict_types=1);

namespace App\Modules\Time\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** A week of time was approved (published event; 24C uses it for cost and billing). */
final readonly class TimesheetApproved
{
    use Dispatchable;

    public function __construct(
        public string $groupId,
        public string $companyId,
        public string $sheetId,
        public string $userId,
        public string $weekStart,
        public int $totalMinutes,
    ) {}
}
