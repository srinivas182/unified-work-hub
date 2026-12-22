<?php

declare(strict_types=1);

namespace App\Modules\Targets\Support;

use Carbon\CarbonImmutable;

/**
 * South African public holidays (Public Holidays Act 36 of 1994): the twelve
 * holidays, with Easter worked out, plus the Monday after any holiday that
 * falls on a Sunday, plus one-off days the President declares (config).
 */
final class SouthAfricanHolidays
{
    /** @return array<string, string> Y-m-d => name */
    public static function for(int $year): array
    {
        $easter = self::easterSunday($year);
        $days = [
            "{$year}-01-01" => 'New Year’s Day',
            "{$year}-03-21" => 'Human Rights Day',
            $easter->subDays(2)->format('Y-m-d') => 'Good Friday',
            $easter->addDay()->format('Y-m-d') => 'Family Day',
            "{$year}-04-27" => 'Freedom Day',
            "{$year}-05-01" => 'Workers’ Day',
            "{$year}-06-16" => 'Youth Day',
            "{$year}-08-09" => 'National Women’s Day',
            "{$year}-09-24" => 'Heritage Day',
            "{$year}-12-16" => 'Day of Reconciliation',
            "{$year}-12-25" => 'Christmas Day',
            "{$year}-12-26" => 'Day of Goodwill',
        ];
        foreach ($days as $date => $name) {
            $day = CarbonImmutable::parse($date);
            if ($day->isSunday()) {
                $monday = $day->addDay()->format('Y-m-d');
                $days[$monday] ??= $name.' (observed)';
            }
        }
        foreach ((array) config('uwh.targets.declared_holidays', []) as $date) {
            if (is_string($date) && str_starts_with($date, (string) $year)) {
                $days[$date] ??= 'Declared public holiday';
            }
        }
        ksort($days);

        return $days;
    }

    public static function is(string $date): bool
    {
        return isset(self::for((int) substr($date, 0, 4))[$date]);
    }

    /** Anonymous Gregorian algorithm (Meeus/Jones/Butcher). */
    private static function easterSunday(int $year): CarbonImmutable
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

        return CarbonImmutable::create($year, $month, $day, 0, 0, 0, 'UTC') ?: throw new \LogicException('Bad date');
    }
}
