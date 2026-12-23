<?php

declare(strict_types=1);

namespace App\Support\Dates;

use Illuminate\Support\Carbon;

/**
 * South African public holidays (Public Holidays Act 36 of 1994): the twelve
 * holidays, Easter-based Good Friday and Family Day, a holiday on a Sunday
 * moving to the Monday, and once-off days declared for elections.
 */
final class SouthAfricanHolidays
{
    /** Once-off public holidays declared by the President (elections). */
    private const ONCE_OFF = [
        '2024-05-29' => 'General elections',
        '2026-11-04' => 'Local government elections',
    ];

    /** @return array<string, string> date (Y-m-d) => name, in date order */
    public static function southAfrica(int $year): array
    {
        $easter = self::easter($year);
        $days = [
            sprintf('%d-01-01', $year) => 'New Year’s Day',
            sprintf('%d-03-21', $year) => 'Human Rights Day',
            $easter->copy()->subDays(2)->toDateString() => 'Good Friday',
            $easter->copy()->addDay()->toDateString() => 'Family Day',
            sprintf('%d-04-27', $year) => 'Freedom Day',
            sprintf('%d-05-01', $year) => 'Workers’ Day',
            sprintf('%d-06-16', $year) => 'Youth Day',
            sprintf('%d-08-09', $year) => 'National Women’s Day',
            sprintf('%d-09-24', $year) => 'Heritage Day',
            sprintf('%d-12-16', $year) => 'Day of Reconciliation',
            sprintf('%d-12-25', $year) => 'Christmas Day',
            sprintf('%d-12-26', $year) => 'Day of Goodwill',
        ];
        $out = $days;
        foreach ($days as $date => $name) {
            $d = Carbon::parse($date);
            if ($d->isSunday()) {
                $monday = $d->copy()->addDay()->toDateString();
                // Christmas on a Sunday makes Goodwill (Monday) already a holiday: the next free day is Tuesday.
                while (isset($out[$monday]) && $out[$monday] !== $name.' (observed)') {
                    $monday = Carbon::parse($monday)->addDay()->toDateString();
                }
                $out[$monday] = $name.' (observed)';
            }
        }
        foreach (self::ONCE_OFF as $date => $name) {
            if (str_starts_with($date, (string) $year)) {
                $out[$date] = $name;
            }
        }
        ksort($out);

        return $out;
    }

    /** Easter Sunday (Gregorian), by the anonymous Gregorian algorithm. */
    public static function easter(int $year): Carbon
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = (($h + $l - 7 * $m + 114) % 31) + 1;

        return Carbon::createFromDate($year, $month, $day)->startOfDay();
    }
}
