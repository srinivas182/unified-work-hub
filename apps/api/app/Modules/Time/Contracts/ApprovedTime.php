<?php

declare(strict_types=1);

namespace App\Modules\Time\Contracts;

/** Approved timesheet hours for payroll (Sprint 38C, ADR-0107). */
interface ApprovedTime
{
    /**
     * Minutes on approved weekly timesheets for each week (Monday) that starts in the period,
     * and the weeks in it that aren't approved yet.
     *
     * @return array{weeks: array<string, int>, waiting: list<string>}
     */
    public function forPay(string $userId, string $companyId, string $from, string $to): array;
}
