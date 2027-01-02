<?php

declare(strict_types=1);

namespace App\Modules\Staff\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** Someone's last day was set or changed (Staff "last day"). Identity ends their access to the company when the day is over; Payroll stops paying them for periods after it. */
final class StaffLeaving
{
    use Dispatchable;

    public function __construct(
        public string $groupId,
        public string $companyId,
        public string $staffRecordId,
        public ?string $userId,
        public string $lastDay,
    ) {}
}
