<?php

declare(strict_types=1);

namespace App\Modules\Leave\Services;

use App\Support\Dates\SouthAfricanHolidays;
use Illuminate\Support\Carbon;

/**
 * South African public holidays (Public Holidays Act 36 of 1994): the twelve
 * holidays, Easter-based Good Friday and Family Day, a holiday on a Sunday
 * moving to the Monday, and once-off days declared for elections.
 */
final class Holidays
{
    /** @return array<string, string> date => name (now shared in App\Support\Dates, Sprint 27A) */
    public static function southAfrica(int $year): array
    {
        return SouthAfricanHolidays::southAfrica($year);
    }

    public static function easter(int $year): Carbon
    {
        return SouthAfricanHolidays::easter($year);
    }
}
