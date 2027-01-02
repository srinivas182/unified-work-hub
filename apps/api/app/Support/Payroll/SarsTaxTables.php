<?php

declare(strict_types=1);

namespace App\Support\Payroll;

use Carbon\CarbonImmutable;

/**
 * SARS tax tables as data, one entry per tax year (it ends on the last day of
 * February). The years below ship with the code; HQ can add or correct a year
 * on its Platform page ("Payroll tax tables"), which reaches every cell as the
 * `uwh.payroll.tax_tables` setting (JSON keyed by the year the tax year ends).
 * A year HQ sends wins over the built-in one. Amounts are in cents, rates in
 * basis points. Nothing here is guessed: a year nobody has loaded is simply
 * missing, and Payroll decides what to do about it.
 *
 * 2027 tax year (1 March 2026 – 28 February 2027): SARS "Rates of tax for
 * individuals", "Medical tax credit rates" and the PAYE-GEN-01-G01 guide for
 * employers; UIF ceiling from 1 June 2021 (Government Gazette 44641).
 *
 * @phpstan-type Figures array{from: string, to: string, brackets: list<array{0: int, 1: int, 2: int}>, rebates: array{primary: int, secondary: int, tertiary: int},
 *               thresholds: array{under65: int, from65: int, from75: int}, medical_credit: array{first_two: int, each_more: int}, uif_ceiling_month: int,
 *               uif_bp: int, sdl_bp: int, sdl_payroll_threshold: int, retirement_cap_bp: int, retirement_cap_year: int, bcea_threshold_year: int}
 */
final class SarsTaxTables
{
    public const CONFIG_KEY = 'uwh.payroll.tax_tables';

    /** @var array<int, Figures> */
    private const BUILT_IN = [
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

    private const INT_FIELDS = ['uif_ceiling_month', 'uif_bp', 'sdl_bp', 'sdl_payroll_threshold', 'retirement_cap_bp', 'retirement_cap_year', 'bcea_threshold_year'];

    /**
     * Every tax year we have figures for, built-in and from HQ, oldest first.
     *
     * @return array<int, Figures>
     */
    public static function years(): array
    {
        $years = self::BUILT_IN;
        $raw = config(self::CONFIG_KEY);
        if (is_string($raw) && trim($raw) !== '') {
            foreach (self::parse($raw)['years'] as $year => $figures) {
                $years[$year] = $figures;
            }
        }
        ksort($years);

        return $years;
    }

    /**
     * Reads HQ's JSON. Each year is checked on its own: a broken year is left
     * out (and named in problems) so it can't break the good ones.
     *
     * @return array{years: array<int, Figures>, problems: list<string>}
     */
    public static function parse(string $json): array
    {
        $decoded = json_decode($json, true);
        if (! is_array($decoded)) {
            return ['years' => [], 'problems' => ['The tax tables must be JSON, like {"2028": {…}}.']];
        }
        $years = [];
        $problems = [];
        foreach ($decoded as $key => $figures) {
            $year = is_int($key) || (is_string($key) && preg_match('/^\d{4}$/', $key) === 1) ? (int) $key : 0;
            if ($year < 2000 || $year > 2100) {
                $problems[] = 'Each tax year is the year it ends, like 2028.';

                continue;
            }
            $clean = self::figures($year, $figures);
            if ($clean === null) {
                $problems[] = "The figures for the tax year ending February {$year} aren’t complete or don’t match that year.";

                continue;
            }
            $years[$year] = $clean;
        }

        return ['years' => $years, 'problems' => $problems];
    }

    /** The first and last day of the tax year ending in February of this year. */
    public static function from(int $year): string
    {
        return ($year - 1).'-03-01';
    }

    public static function to(int $year): string
    {
        return CarbonImmutable::create($year, 2, 1)?->endOfMonth()->toDateString() ?? $year.'-02-28';
    }

    /** @return Figures|null */
    private static function figures(int $year, mixed $f): ?array
    {
        if (! is_array($f) || ($f['from'] ?? null) !== self::from($year) || ($f['to'] ?? null) !== self::to($year)) {
            return null;
        }
        $brackets = [];
        foreach (is_array($f['brackets'] ?? null) ? $f['brackets'] : [] as $b) {
            if (! is_array($b) || count($b) !== 3 || ! self::ints(array_values($b))) {
                return null;
            }
            $b = array_values($b);
            $brackets[] = [(int) $b[0], (int) $b[1], (int) $b[2]];
        }
        if ($brackets === [] || $brackets[0][0] !== 0) {
            return null;
        }
        $rebates = self::group($f['rebates'] ?? null, ['primary', 'secondary', 'tertiary']);
        $thresholds = self::group($f['thresholds'] ?? null, ['under65', 'from65', 'from75']);
        $medical = self::group($f['medical_credit'] ?? null, ['first_two', 'each_more']);
        if ($rebates === null || $thresholds === null || $medical === null) {
            return null;
        }
        $ints = [];
        foreach (self::INT_FIELDS as $k) {
            if (! isset($f[$k]) || ! is_int($f[$k]) || $f[$k] < 0) {
                return null;
            }
            $ints[$k] = $f[$k];
        }

        return [
            'from' => self::from($year), 'to' => self::to($year), 'brackets' => $brackets,
            'rebates' => ['primary' => $rebates['primary'], 'secondary' => $rebates['secondary'], 'tertiary' => $rebates['tertiary']],
            'thresholds' => ['under65' => $thresholds['under65'], 'from65' => $thresholds['from65'], 'from75' => $thresholds['from75']],
            'medical_credit' => ['first_two' => $medical['first_two'], 'each_more' => $medical['each_more']],
            'uif_ceiling_month' => $ints['uif_ceiling_month'], 'uif_bp' => $ints['uif_bp'], 'sdl_bp' => $ints['sdl_bp'],
            'sdl_payroll_threshold' => $ints['sdl_payroll_threshold'], 'retirement_cap_bp' => $ints['retirement_cap_bp'],
            'retirement_cap_year' => $ints['retirement_cap_year'], 'bcea_threshold_year' => $ints['bcea_threshold_year'],
        ];
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, int>|null
     */
    private static function group(mixed $value, array $keys): ?array
    {
        if (! is_array($value)) {
            return null;
        }
        $out = [];
        foreach ($keys as $k) {
            if (! isset($value[$k]) || ! is_int($value[$k]) || $value[$k] < 0) {
                return null;
            }
            $out[$k] = $value[$k];
        }

        return $out;
    }

    /** @param  list<mixed>  $values */
    private static function ints(array $values): bool
    {
        foreach ($values as $v) {
            if (! is_int($v) || $v < 0) {
                return false;
            }
        }

        return true;
    }
}
