<?php

declare(strict_types=1);

namespace App\Modules\Staff\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** Someone's last day is over. Identity makes sure their access to the company has ended and signs them out there; Payroll marks them as left. Final pay, leave pay-out and the UI-19 are not worked out yet. */
final class StaffLeft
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
