<?php

declare(strict_types=1);

namespace App\Modules\Payroll\Services;

use App\Modules\Payroll\Models\Employee;
use App\Modules\Payroll\Models\EmployeeItem;
use App\Modules\Payroll\Models\PayItem;
use App\Modules\Payroll\Permissions;
use App\Modules\Payroll\Services\Tax\PayCalculator;
use App\Modules\Payroll\Services\Tax\TaxYear;
use App\Support\Http\ProblemException;

/**
 * Works out one person's pay for a pay date from their pay details, regular earnings and deductions, and anything
 * once-off (Sprint 37B). Used for "What they'd get" and, from 37C, for pay runs.
 *
 * @phpstan-import-type Payslip from PayCalculator
 */
final readonly class PayPreview
{
    public function __construct(private PayCalculator $calculator, private PayrollSetup $setup, private PayrollAccess $access) {}

    /**
     * @param  list<array{item_id: string, amount_minor: int}>  $extras
     * @param  array{hours?: int|float|null, overtime_hours?: float, double_hours?: float, unpaid_days?: float}  $time
     * @return Payslip
     */
    public function preview(Employee $e, string $payDate, array $extras = [], array $time = []): array
    {
        $this->access->assert(Permissions::MANAGE, $e->company_id, 'Only people who manage payroll can see this.');

        return $this->calculate($e, $payDate, $extras, $time);
    }

    /**
     * The calculation without the permission check, for pay runs (the run checks it).
     *
     * @param  list<array{item_id: string, amount_minor: int}>  $extras
     * @param  array{hours?: int|float|null, overtime_hours?: float, double_hours?: float, unpaid_days?: float}  $time
     * @param  bool|null  $sdlLiable  pass it in when working out many payslips at once, so it's asked once (ADR-0111)
     * @return Payslip
     */
    public function calculate(Employee $e, string $payDate, array $extras = [], array $time = [], ?bool $sdlLiable = null): array
    {
        $catalogue = PayItem::query()->where('company_id', $e->company_id)->get()->keyBy('id');
        $byKey = $catalogue->keyBy('key');
        $basic = $byKey['basic'] ?? throw new ProblemException(409, 'missing-item', 'Basic salary is missing', 'Open payroll settings once to set up the earnings and deductions.');
        $regular = [];
        foreach (EmployeeItem::query()->where('employee_id', $e->id)->get() as $ei) {
            $item = $catalogue[$ei->item_id] ?? null;
            if ($item !== null && $item->archived_at === null) {
                $regular[] = ['item' => $item, 'amount_minor' => $ei->amount_minor, 'percent_bp' => $ei->percent_bp];
            }
        }
        $once = [];
        foreach ($extras as $x) {
            $item = $catalogue[$x['item_id']] ?? throw new ProblemException(422, 'validation', 'Some details need fixing', 'Choose one of this company’s earnings or deductions.');
            if ($item->key === 'basic' || $item->key === 'overtime') {
                throw new ProblemException(422, 'validation', 'Some details need fixing', $item->name.' is worked out from pay and hours.');
            }
            $once[] = ['item' => $item, 'amount_minor' => $x['amount_minor']];
        }

        return $this->calculator->calculate($e, $basic, $byKey['overtime'] ?? null, $regular, $once, $time, $payDate, $sdlLiable ?? $this->sdlLiable($e->company_id, $payDate));
    }

    /** Whether the company pays SDL: as set, or (by default) once its yearly payroll is over R500 000. */
    public function sdlLiable(string $companyId, string $payDate): bool
    {
        $setting = $this->setup->settings($companyId)->sdl;
        if ($setting !== 'auto') {
            return $setting === 'yes';
        }
        $year = 0;
        foreach (Employee::query()->where('company_id', $companyId)->where('status', 'active')->get() as $e) {
            $year += $e->basis === 'salary' ? (int) $e->salary_minor * 12 : (int) $e->hourly_rate_minor * $e->hours_per_week * 52;
        }

        return $year > TaxYear::for($payDate)->figures['sdl_payroll_threshold'];
    }
}
