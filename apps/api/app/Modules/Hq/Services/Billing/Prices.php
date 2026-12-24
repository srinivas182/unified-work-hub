<?php

declare(strict_types=1);

namespace App\Modules\Hq\Services\Billing;

use App\Modules\Hq\Models\Package;
use App\Support\Money\Vat;
use Illuminate\Support\Carbon;

/**
 * Prices in rand (Sprint 29C): a package's price per person a month, before
 * VAT, with 15% VAT added. A change part-way through a month is charged for
 * the days left; a smaller package waits for the next charge.
 */
final class Prices
{
    public static function monthly(Package $package, int $seats): int
    {
        return $package->price_per_seat_minor * max($seats, $package->min_seats);
    }

    public static function vat(int $subtotal): int
    {
        return intdiv($subtotal * Vat::standardRate() + 5000, 10000);
    }

    /** The month that starts on a day: 18 Jan to 17 Feb. */
    public static function periodEnd(Carbon $start): Carbon
    {
        return $start->copy()->addMonthNoOverflow()->subDay();
    }

    /** The part of a monthly difference for the days left, today included. */
    public static function prorate(int $monthlyDifference, Carbon $periodStart, Carbon $nextCharge, Carbon $today): int
    {
        $days = max(1, (int) $periodStart->diffInDays($nextCharge));
        $left = max(0, (int) $today->diffInDays($nextCharge));

        return intdiv($monthlyDifference * $left + intdiv($days, 2), $days);
    }

    public static function money(int $minor): string
    {
        return 'R '.number_format($minor / 100, 2, '.', ' ');
    }
}
