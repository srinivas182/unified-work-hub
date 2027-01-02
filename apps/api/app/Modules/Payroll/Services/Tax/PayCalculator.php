<?php

declare(strict_types=1);

namespace App\Modules\Payroll\Services\Tax;

use App\Modules\Payroll\Models\Employee;
use App\Modules\Payroll\Models\PayItem;

/**
 * One person's pay for one period (Sprint 37B, ADR-0103): earnings,
 * overtime, deductions, PAYE, UIF, SDL and net pay. Amounts in cents.
 *
 * PAYE uses SARS's annualising method: the period's regular taxable pay is
 * made into a year, taxed with the year's brackets less the age rebates, and
 * brought back to the period, less the medical scheme fees credit. Irregular
 * pay (bonuses) is taxed as the extra tax it adds to the year. Retirement
 * fund contributions (the person's and the company's) lower taxable pay up to
 * 27.5% of it and the yearly cap.
 *
 * @phpstan-type Line array{item_id: string|null, key: string, name: string, sars_code: string|null, amount_minor: int}
 * @phpstan-type Payslip array{tax_year: int, periods: int, earnings: list<Line>, deductions: list<Line>, employer: list<Line>,
 *     gross_minor: int, taxable_minor: int, retirement_minor: int, paye_minor: int, uif_employee_minor: int, uif_employer_minor: int, sdl_minor: int,
 *     deductions_minor: int, net_minor: int, cost_minor: int, medical_credit_minor: int, hourly_rate_minor: int, notes: list<string>}
 */
final class PayCalculator
{
    public const PERIODS = ['monthly' => 12, 'fortnightly' => 26, 'weekly' => 52];

    /** Pay that SARS treats as irregular (taxed on top of the year), by item key. */
    private const IRREGULAR = ['bonus'];

    /**
     * @param  list<array{item: PayItem, amount_minor: int|null, percent_bp: int|null}>  $regular  the person's regular earnings and deductions
     * @param  list<array{item: PayItem, amount_minor: int}>  $extras  once-off amounts this period
     * @param  array{hours?: int|float|null, overtime_hours?: float, double_hours?: float, unpaid_days?: float}  $time  hours worked (hourly pay) and overtime
     * @return Payslip
     */
    public function calculate(Employee $e, PayItem $basicItem, ?PayItem $overtimeItem, array $regular, array $extras, array $time, string $payDate, bool $sdlLiable): array
    {
        $year = TaxYear::for($payDate);
        $periods = self::PERIODS[$e->frequency] ?? 12;
        $hourly = $e->basis === 'hourly' ? (int) $e->hourly_rate_minor : (int) round((int) $e->salary_minor * 12 / (52 * max($e->hours_per_week, 1)));
        $normalHours = $e->hours_per_week * 52 / $periods;
        $basic = $e->basis === 'salary' ? intdiv((int) $e->salary_minor * 12, $periods) : (int) round($hourly * (float) ($time['hours'] ?? $normalHours));
        $notes = [];
        $unpaid = (float) ($time['unpaid_days'] ?? 0);
        if ($e->basis === 'salary' && $unpaid > 0) {
            $cut = min($basic, (int) round((int) $e->salary_minor * 12 / 260 * $unpaid)); // a day's pay on a five-day week
            $basic -= $cut;
            $notes[] = 'Less '.rtrim(rtrim(number_format($unpaid, 1, '.', ''), '0'), '.').' '.($unpaid === 1.0 ? 'day' : 'days').' of unpaid leave (R '.number_format($cut / 100, 2, '.', ' ').').';
        }

        $earnings = [self::line($basicItem, $basic)];
        $deductions = $employer = [];
        $overtime = (float) ($time['overtime_hours'] ?? 0);
        $double = (float) ($time['double_hours'] ?? 0);
        if (($overtime > 0 || $double > 0) && $overtimeItem !== null) {
            $earnings[] = self::line($overtimeItem, (int) round($hourly * 1.5 * $overtime + $hourly * 2 * $double));
            if ($e->basis === 'salary' && (int) $e->salary_minor * 12 > $year->figures['bcea_threshold_year']) {
                $notes[] = 'Earns more than the BCEA threshold (R269 600.90 a year), so overtime pay isn’t required by law. It’s paid because you added it.';
            }
        }
        foreach ($regular as $r) {
            $amount = $r['item']->calc === 'percent' ? intdiv($basic * (int) $r['percent_bp'], 10000) : (int) $r['amount_minor'] * 12 / $periods;
            self::place($r['item'], (int) round($amount), $earnings, $deductions, $employer);
        }
        foreach ($extras as $x) {
            self::place($x['item'], $x['amount_minor'], $earnings, $deductions, $employer);
        }

        // What counts for tax, UIF and the retirement deduction.
        $catalogue = [];
        foreach ([$basicItem, $overtimeItem, ...array_column($regular, 'item'), ...array_column($extras, 'item')] as $item) {
            if ($item !== null) {
                $catalogue[$item->key] = $item;
            }
        }
        $regularTaxable = $irregularTaxable = $uifPay = $retirement = 0;
        foreach ([...$earnings, ...$employer] as $l) {
            $item = $catalogue[$l['key']];
            $taxable = intdiv($l['amount_minor'] * $item->taxable_bp, 10000);
            if ($item->kind === 'employer' && ! in_array($item->sars_code, ['3817', '3810', '3825', '3826'], true)) {
                $taxable = 0; // a company cost that isn't a taxable benefit
            }
            if (in_array($item->key, self::IRREGULAR, true)) {
                $irregularTaxable += $taxable;
            } else {
                $regularTaxable += $taxable;
            }
            if ($item->kind === 'earning' && $item->uif) {
                $uifPay += $l['amount_minor'];
            }
            if ($item->kind === 'employer' && $item->reduces_tax) {
                $retirement += $l['amount_minor'];
            }
        }
        foreach ($deductions as $l) {
            if ($catalogue[$l['key']]->reduces_tax) {
                $retirement += $l['amount_minor'];
            }
        }

        $annualPay = $regularTaxable * $periods;
        $annualRetirement = min($retirement * $periods, intdiv($annualPay * $year->figures['retirement_cap_bp'], 10000), $year->figures['retirement_cap_year']);
        $annualTaxable = max(0, $annualPay - $annualRetirement);
        $rebates = $year->rebates($e->date_of_birth?->toDateString());
        $yearTax = max(0, $year->tax($annualTaxable) - $rebates);
        $medical = (int) round($year->medicalCreditMonth($e->medical_members) * 12 / $periods);
        $regularPaye = max(0, (int) round($yearTax / $periods) - $medical);
        $irregularPaye = $irregularTaxable > 0 ? max(0, $year->tax($annualTaxable + $irregularTaxable) - $rebates) - $yearTax : 0;
        $paye = $regularPaye + $irregularPaye;
        if ($yearTax === 0) {
            $notes[] = 'Below the tax threshold for the year, so no PAYE.';
        }

        $ceiling = intdiv($year->figures['uif_ceiling_month'] * 12, $periods);
        $uif = (int) round(min($uifPay, $ceiling) * $year->figures['uif_bp'] / 10000);
        $gross = array_sum(array_column($earnings, 'amount_minor'));
        $sdl = $sdlLiable ? (int) round(($gross + array_sum(array_map(static fn (array $l): int => in_array($catalogue[$l['key']]->sars_code, ['3817', '3810'], true) ? $l['amount_minor'] : 0, $employer))) * $year->figures['sdl_bp'] / 10000) : 0;
        $deducted = array_sum(array_column($deductions, 'amount_minor'));
        $net = $gross - $paye - $uif - $deducted;
        if ($net < 0) {
            $notes[] = 'Deductions are more than the pay. Lower a deduction before paying.';
        }
        if ($year->provisional) {
            $notes[] = TaxYear::PROVISIONAL_NOTICE;
        }

        return [
            'tax_year' => $year->year, 'periods' => $periods, 'earnings' => $earnings, 'deductions' => $deductions, 'employer' => $employer,
            'gross_minor' => $gross, 'taxable_minor' => intdiv($annualTaxable, $periods) + $irregularTaxable, 'retirement_minor' => intdiv($annualRetirement, $periods),
            'paye_minor' => $paye, 'uif_employee_minor' => $uif, 'uif_employer_minor' => $uif, 'sdl_minor' => $sdl,
            'deductions_minor' => $deducted, 'net_minor' => $net, 'cost_minor' => $gross + array_sum(array_column($employer, 'amount_minor')) + $uif + $sdl,
            'medical_credit_minor' => min($medical, (int) round($yearTax / $periods)), 'hourly_rate_minor' => $hourly, 'notes' => $notes,
        ];
    }

    /**
     * @param  list<Line>  $earnings
     * @param  list<Line>  $deductions
     * @param  list<Line>  $employer
     */
    private static function place(PayItem $item, int $amount, array &$earnings, array &$deductions, array &$employer): void
    {
        if ($amount <= 0) {
            return;
        }
        match ($item->kind) {
            'deduction' => $deductions[] = self::line($item, $amount),
            'employer' => $employer[] = self::line($item, $amount),
            default => $earnings[] = self::line($item, $amount),
        };
    }

    /** @return Line */
    private static function line(PayItem $item, int $amount): array
    {
        return ['item_id' => $item->id, 'key' => $item->key, 'name' => $item->name, 'sars_code' => $item->sars_code, 'amount_minor' => $amount];
    }
}
