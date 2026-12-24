<?php

declare(strict_types=1);

namespace App\Modules\Payroll\Privacy;

use App\Modules\Payroll\Models\Employee;
use App\Modules\Payroll\Models\PayRun;
use App\Modules\Payroll\Models\PayRunLine;
use App\Modules\Staff\Contracts\StaffDirectory;
use App\Support\Privacy\PersonalDataSource;

/** A person's own pay details (Sprint 37A). Numbers are shown by their last four digits, as on screen. */
final readonly class PayrollPersonalData implements PersonalDataSource
{
    public function __construct(private StaffDirectory $staff) {}

    public function label(): string
    {
        return 'Your pay details';
    }

    public function export(string $userId): array
    {
        $ref = $this->staff->forUser($userId);
        $e = $ref !== null ? Employee::query()->where('staff_record_id', $ref->id)->first() : null;
        if ($e === null) {
            return [];
        }

        return [[
            'employee_number' => $e->employee_number, 'pay' => $e->basis === 'salary' ? ['monthly_salary_minor' => $e->salary_minor] : ['hourly_rate_minor' => $e->hourly_rate_minor],
            'tax_number' => $e->tax_number !== null ? 'on file' : 'not given', 'id_number_ending' => $e->id_last4, 'date_of_birth' => $e->date_of_birth?->toDateString(),
            'bank' => $e->bank, 'bank_account_ending' => $e->bank_last4, 'medical_scheme_members' => $e->medical_members,
            'payslips' => array_values(PayRunLine::query()->where('employee_id', $e->id)->whereIn('run_id', PayRun::query()->where('status', 'finalised')->select('id'))->get()
                ->map(static fn (PayRunLine $l): array => ['gross_minor' => $l->gross_minor, 'paye_minor' => (int) $l->payslip['paye_minor'], 'net_minor' => $l->net_minor,
                    'run' => (string) PayRun::query()->whereKey($l->run_id)->value('label')])->all()),
        ]];
    }

    public function erase(string $userId): array
    {
        $ref = $this->staff->forUser($userId);
        if ($ref === null || ! Employee::query()->where('staff_record_id', $ref->id)->exists()) {
            return [];
        }

        return ['Your pay records stay for five years, as the Tax Administration Act (section 29) requires of employers. Only people who manage payroll can see them.'];
    }
}
