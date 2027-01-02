<?php

declare(strict_types=1);

namespace App\Modules\Payroll\Listeners;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Payroll\Models\Employee;
use App\Modules\Staff\Events\StaffLeaving;
use App\Modules\Staff\Events\StaffLeft;
use App\Support\Dates\SaDate;

/**
 * Leavers (Staff "last day"): Payroll keeps their last day, so pay runs for
 * periods that start after it leave them out, and marks them as left once the
 * day is over. The run for the period their last day falls in still includes
 * them, with a reminder to check the final pay: pro-rata pay, the annual leave
 * pay-out, notice pay and the UI-19 aren't worked out yet.
 */
final readonly class PayrollLeavers
{
    public function __construct(private AuditTrail $audit) {}

    public function leaving(StaffLeaving $e): void
    {
        $employee = $this->employee($e->companyId, $e->staffRecordId);
        if ($employee === null || $employee->last_day?->toDateString() === $e->lastDay) {
            return;
        }
        $before = $employee->last_day?->toDateString();
        $employee->forceFill(['last_day' => $e->lastDay] + ($employee->status === 'left' && $e->lastDay >= SaDate::todayString() ? ['status' => 'active'] : []))->save();
        $this->audit->record('payroll.employee.last_day', 'pay_employee', $employee->id, $employee->company_id, ['before' => ['last_day' => $before], 'after' => ['last_day' => $e->lastDay]]);
    }

    public function left(StaffLeft $e): void
    {
        $employee = $this->employee($e->companyId, $e->staffRecordId);
        if ($employee === null || $employee->status === 'left') {
            return;
        }
        $employee->forceFill(['status' => 'left', 'last_day' => $e->lastDay])->save();
        $this->audit->record('payroll.employee.left', 'pay_employee', $employee->id, $employee->company_id, ['after' => ['last_day' => $e->lastDay]]);
    }

    private function employee(string $companyId, string $staffRecordId): ?Employee
    {
        return Employee::query()->where('company_id', $companyId)->where('staff_record_id', $staffRecordId)->first();
    }
}
