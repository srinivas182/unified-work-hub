<?php

declare(strict_types=1);

namespace App\Modules\Payroll\Services\Tax;

use App\Support\Dates\SaDate;
use App\Support\Http\ProblemException;
use App\Support\Payroll\SarsTaxTables;
use Carbon\CarbonImmutable;

/**
 * SARS figures for one tax year (Sprint 37B, ADR-0103). Amounts in cents.
 * The tables are data (App\Support\Payroll\SarsTaxTables): they ship with
 * the code and HQ can load a new year as soon as SARS publishes it.
 *
 * SARS publishes the next year's tables in the February Budget, days before
 * 1 March. So payroll doesn't stop when a new tax year starts without them,
 * the latest year we have is carried forward for the year straight after it
 * and marked provisional; payroll admins see a plain warning (notice()). A
 * pay date further out, or before the first year we have, is refused.
 */
final readonly class TaxYear
{
    public const PROVISIONAL_NOTICE = 'These are last year’s tax tables; SARS hasn’t published the new ones yet. Check your payslips once they’re loaded.';

    /**
     * @param  array{from: string, to: string, brackets: list<array{0: int, 1: int, 2: int}>, rebates: array{primary: int, secondary: int, tertiary: int},
     *               thresholds: array{under65: int, from65: int, from75: int}, medical_credit: array{first_two: int, each_more: int}, uif_ceiling_month: int,
     *               uif_bp: int, sdl_bp: int, sdl_payroll_threshold: int, retirement_cap_bp: int, retirement_cap_year: int, bcea_threshold_year: int}  $figures
     */
    private function __construct(public int $year, public array $figures, public bool $provisional = false) {}

    /** The tax year a pay date falls in (it ends on the last day of February). */
    public static function for(string $payDate): self
    {
        $year = self::yearOf(CarbonImmutable::parse($payDate));
        $years = SarsTaxTables::years();
        if (isset($years[$year])) {
            return new self($year, $years[$year]);
        }
        $known = array_keys($years);
        if ($known === []) {
            throw new ProblemException(422, 'tax-year-missing', 'Tax tables not loaded', 'We don’t have any SARS tables loaded. Ask support to load them.');
        }
        $latest = max($known);
        if ($year === $latest + 1) {
            // Last year's figures, over this year's dates (ages and certificates go by the real year).
            return new self($year, ['from' => SarsTaxTables::from($year), 'to' => SarsTaxTables::to($year)] + $years[$latest], true);
        }
        $first = min($known);

        throw new ProblemException(422, 'tax-year-missing', 'Tax tables not loaded', 'We don’t have the SARS tables for the tax year ending February '.$year.' yet. Pay dates from '
            .CarbonImmutable::parse(SarsTaxTables::from($first))->format('j F Y').' to '.CarbonImmutable::parse(SarsTaxTables::to($latest + 1))->format('j F Y').' work now.');
    }

    /**
     * The warning for payroll admins, or null: from 1 February when next
     * year's tables aren't loaded yet, and all year while pay uses
     * provisional (carried forward) tables.
     */
    public static function notice(?CarbonImmutable $today = null): ?string
    {
        $today ??= SaDate::todayImmutable();
        $years = SarsTaxTables::years();
        $current = self::yearOf($today);
        if (! isset($years[$current]) || ($today->month === 2 && ! isset($years[$current + 1]))) {
            return self::PROVISIONAL_NOTICE;
        }

        return null;
    }

    private static function yearOf(CarbonImmutable $d): int
    {
        return $d->month >= 3 ? $d->year + 1 : $d->year;
    }

    /** Normal tax on a year's taxable income, before rebates. */
    public function tax(int $annualTaxable): int
    {
        $tax = 0;
        foreach ($this->figures['brackets'] as [$from, $base, $bp]) {
            if ($annualTaxable > $from) {
                $tax = $base + intdiv(($annualTaxable - $from) * $bp, 10000);
            }
        }

        return $tax;
    }

    /** Rebates for someone's age on the last day of the tax year. */
    public function rebates(?string $dateOfBirth): int
    {
        $r = $this->figures['rebates'];
        $age = $this->age($dateOfBirth);

        return $r['primary'] + ($age >= 65 ? $r['secondary'] : 0) + ($age >= 75 ? $r['tertiary'] : 0);
    }

    public function age(?string $dateOfBirth): int
    {
        return $dateOfBirth === null ? 0 : (int) floor(CarbonImmutable::parse($dateOfBirth)->diffInYears(CarbonImmutable::parse($this->figures['to'])));
    }

    /** The medical scheme fees tax credit for a month, for this many people on the scheme. */
    public function medicalCreditMonth(int $members): int
    {
        $m = $this->figures['medical_credit'];

        return $members <= 0 ? 0 : $m['first_two'] * min($members, 2) + $m['each_more'] * max($members - 2, 0);
    }

    public function to(): string
    {
        return $this->figures['to'];
    }
}
