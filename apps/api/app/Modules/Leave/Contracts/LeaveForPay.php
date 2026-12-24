<?php

declare(strict_types=1);

namespace App\Modules\Leave\Contracts;

/** Leave in a pay period, for payroll (Sprint 38C, ADR-0107). */
interface LeaveForPay
{
    /**
     * Approved leave working days that fall in the period: unpaid days (which reduce pay), paid days
     * by type (for the payslip), and days still waiting for approval.
     *
     * @return array{unpaid: float, paid: list<array{name: string, days: float}>, waiting: float}
     */
    public function inPeriod(string $staffRecordId, string $from, string $to): array;
}
