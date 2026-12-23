<?php

declare(strict_types=1);

namespace App\Support\Dates;

use Illuminate\Support\Carbon;

/**
 * SARS deadlines that follow a fixed rule (Sprint 27A, ADR-0067), moved to the
 * business day before when they fall on a weekend or public holiday. Dates
 * SARS announces each year (the filing season) are not guessed; firms add those.
 */
final class SarsDates
{
    /**
     * The rule-based SARS dates between two days.
     *
     * @return list<array{date: string, label: string, rule: string}>
     */
    public static function between(Carbon $from, Carbon $to): array
    {
        $out = [];
        $month = $from->copy()->startOfMonth();
        while ($month->lte($to)) {
            $y = $month->year;
            $m = $month->month;
            // EMP201: PAYE, UIF and SDL for last month, by the 7th.
            $out[] = ['date' => self::businessDayOnOrBefore(Carbon::createFromDate($y, $m, 7)), 'label' => 'EMP201 (PAYE, UIF, SDL) for '.$month->copy()->subMonthNoOverflow()->format('F Y'),
                'rule' => 'By the 7th of the next month'];
            // VAT201 (e-filing): the last business day of the month after the period.
            $out[] = ['date' => self::lastBusinessDay($y, $m), 'label' => 'VAT201 for '.$month->copy()->subMonthNoOverflow()->format('F Y').' (if that month ends your VAT period)',
                'rule' => 'Last business day of the month after the VAT period (e-filing)'];
            if ($m === 8) {
                $out[] = ['date' => self::lastBusinessDay($y, 8), 'label' => 'Provisional tax, first payment (February year-end)', 'rule' => 'Last business day of August'];
            }
            if ($m === 2) {
                $out[] = ['date' => self::lastBusinessDay($y, 2), 'label' => 'Provisional tax, second payment (February year-end)', 'rule' => 'Last business day of February'];
            }
            $month->addMonthNoOverflow();
        }

        return array_values(array_filter($out, fn (array $d): bool => $d['date'] >= $from->toDateString() && $d['date'] <= $to->toDateString()));
    }

    /**
     * When a claim prescribes under the Prescription Act 68 of 1969, s11.
     *
     * @return array{date: string, years: int, rule: string}
     */
    public static function prescription(string $kind, Carbon $from): array
    {
        [$years, $rule] = match ($kind) {
            'judgment' => [30, 'Judgment debts and debts secured by a mortgage bond: 30 years'],
            'state' => [15, 'Debts owed to the State (such as tax): 15 years'],
            'bill' => [6, 'Bills of exchange and other negotiable instruments: 6 years'],
            default => [3, 'Most other debts, including contract and delict claims: 3 years'],
        };

        return ['date' => $from->copy()->addYearsNoOverflow($years)->subDay()->toDateString(), 'years' => $years, 'rule' => $rule];
    }

    public static function lastBusinessDay(int $year, int $month): string
    {
        return self::businessDayOnOrBefore(Carbon::createFromDate($year, $month, 1)->endOfMonth()->startOfDay());
    }

    public static function businessDayOnOrBefore(Carbon $day): string
    {
        $d = $day->copy()->startOfDay();
        for ($i = 0; $i < 10; $i++) {
            $holidays = SouthAfricanHolidays::southAfrica($d->year);
            if (! $d->isWeekend() && ! isset($holidays[$d->toDateString()])) {
                break;
            }
            $d->subDay();
        }

        return $d->toDateString();
    }
}
