<?php

declare(strict_types=1);

namespace App\Modules\Payroll\Services\Tax;

use App\Support\Http\ProblemException;
use Carbon\CarbonImmutable;

/**
 * SARS figures for one tax year (Sprint 37B, ADR-0103). Amounts in cents.
 * Each new year is added here when the Budget is gazetted; a pay date
 * outside the years we have is refused rather than guessed.
 *
 * 2027 tax year (1 March 2026 – 28 February 2027): SARS "Rates of tax for
 * individuals", "Medical tax credit rates" and the PAYE-GEN-01-G01 guide for
 * employers; UIF ceiling from 1 June 2021 (Government Gazette 44641).
 */
final readonly class TaxYear
{
    private const YEARS = [
        2027 => [
            'from' => '2026-03-01', 'to' => '2027-02-28',
            // [from taxable income, base tax, rate in basis points]
            'brackets' => [[0, 0, 1800], [24510000, 4411800, 2600], [38310000, 7999800, 3100], [53020000, 12559900, 3600], [69580000, 18521500, 3900],
                [88700000, 25978300, 4100], [187860000, 66633900, 4500]],
            'rebates' => ['primary' => 1782000, 'secondary' => 976500, 'tertiary' => 324900],
            'thresholds' => ['under65' => 9900000, 'from65' => 15325000, 'from75' => 17130000],
            'medical_credit' => ['first_two' => 37600, 'each_more' => 25400], // a month
            'uif_ceiling_month' => 1771200, 'uif_bp' => 100, 'sdl_bp' => 100, 'sdl_payroll_threshold' => 50000000,
            'retirement_cap_bp' => 2750, 'retirement_cap_year' => 43000000,
            'bcea_threshold_year' => 26960090, // from 1 May 2026, Government Notice 54544
        ],
    ];

    /**
     * @param  array{from: string, to: string, brackets: list<array{0: int, 1: int, 2: int}>, rebates: array{primary: int, secondary: int, tertiary: int},
     *               thresholds: array{under65: int, from65: int, from75: int}, medical_credit: array{first_two: int, each_more: int}, uif_ceiling_month: int,
     *               uif_bp: int, sdl_bp: int, sdl_payroll_threshold: int, retirement_cap_bp: int, retirement_cap_year: int, bcea_threshold_year: int}  $figures
     */
    private function __construct(public int $year, public array $figures) {}

    /** The tax year a pay date falls in (it ends on the last day of February). */
    public static function for(string $payDate): self
    {
        $d = CarbonImmutable::parse($payDate);
        $year = $d->month >= 3 ? $d->year + 1 : $d->year;
        if (! isset(self::YEARS[$year])) {
            throw new ProblemException(422, 'tax-year-missing', 'Tax tables not loaded', 'We don’t have the SARS tables for the tax year ending February '.$year.' yet. Pay dates from 1 March 2026 to 28 February 2027 work now.');
        }

        return new self($year, self::YEARS[$year]);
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
