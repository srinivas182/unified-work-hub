<?php

declare(strict_types=1);

namespace App\Support\Dates;

use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

/**
 * "Today" as people in South Africa see it. Servers run on UTC, so a bare
 * Carbon::today() is still yesterday between 00:00 and 02:00 SAST. Dates are
 * returned as UTC midnight of the South African date, the same way date
 * columns come back from the database, so comparisons line up.
 */
final class SaDate
{
    public const TIMEZONE = 'Africa/Johannesburg';

    public static function today(): Carbon
    {
        return Carbon::parse(self::todayString(), 'UTC');
    }

    public static function todayImmutable(): CarbonImmutable
    {
        return CarbonImmutable::parse(self::todayString(), 'UTC');
    }

    /** Today's South African date as Y-m-d. */
    public static function todayString(): string
    {
        return Carbon::now(self::TIMEZONE)->toDateString();
    }
}
