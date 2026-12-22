<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

/**
 * South African VAT on document lines (Sprint 22A). Pure maths, no storage.
 *
 * - Each line's amount is quantity × unit price, less its discount, rounded to
 *   the cent (half up).
 * - Prices excluding VAT: VAT = net × rate. Prices including VAT: the line
 *   total is the amount and VAT = total × rate / (100% + rate).
 * - VAT is worked out per line and added up, so the lines always add up to
 *   the totals shown.
 * - A company that isn't registered for VAT charges none ("none").
 */
final class Vat
{
    public const CODES = ['standard', 'zero', 'exempt'];

    /** The standard rate in basis points (1500 = 15%). */
    public static function standardRate(): int
    {
        return (int) config('uwh.billing.vat_rate_bp', 1500);
    }

    public static function rateFor(string $code, bool $registered): int
    {
        return $registered && $code === 'standard' ? self::standardRate() : 0;
    }

    /**
     * @param  array{kind: string, quantity_milli: int, unit_price_minor: int, discount_bp: int, vat_code: string}  $line
     * @return array{vat_code: string, vat_rate_bp: int, net_minor: int, vat_minor: int, total_minor: int}
     */
    public static function line(array $line, bool $registered, bool $pricesIncludeVat): array
    {
        if ($line['kind'] !== 'item') {
            return ['vat_code' => 'none', 'vat_rate_bp' => 0, 'net_minor' => 0, 'vat_minor' => 0, 'total_minor' => 0];
        }
        $code = $registered ? $line['vat_code'] : 'none';
        $rate = self::rateFor($code, $registered);
        $amount = self::divRound($line['quantity_milli'] * $line['unit_price_minor'], 1000);
        $amount -= self::divRound($amount * $line['discount_bp'], 10000);
        if ($pricesIncludeVat) {
            $vat = self::divRound($amount * $rate, 10000 + $rate);

            return ['vat_code' => $code, 'vat_rate_bp' => $rate, 'net_minor' => $amount - $vat, 'vat_minor' => $vat, 'total_minor' => $amount];
        }
        $vat = self::divRound($amount * $rate, 10000);

        return ['vat_code' => $code, 'vat_rate_bp' => $rate, 'net_minor' => $amount, 'vat_minor' => $vat, 'total_minor' => $amount + $vat];
    }

    /**
     * Totals and the VAT summary by code, from worked-out lines.
     *
     * @param  list<array{vat_code: string, net_minor: int, vat_minor: int, total_minor: int}>  $lines
     * @return array{subtotal_minor: int, vat_minor: int, total_minor: int, by_code: list<array{vat_code: string, net_minor: int, vat_minor: int}>}
     */
    public static function totals(array $lines): array
    {
        $by = [];
        $net = $vat = $total = 0;
        foreach ($lines as $l) {
            $net += $l['net_minor'];
            $vat += $l['vat_minor'];
            $total += $l['total_minor'];
            if ($l['vat_code'] === 'none' && $l['total_minor'] === 0) {
                continue;
            }
            $by[$l['vat_code']] ??= ['vat_code' => $l['vat_code'], 'net_minor' => 0, 'vat_minor' => 0];
            $by[$l['vat_code']]['net_minor'] += $l['net_minor'];
            $by[$l['vat_code']]['vat_minor'] += $l['vat_minor'];
        }

        return ['subtotal_minor' => $net, 'vat_minor' => $vat, 'total_minor' => $total, 'by_code' => array_values($by)];
    }

    /** Non-negative a / b, rounded half up. */
    private static function divRound(int $a, int $b): int
    {
        return intdiv(2 * $a + $b, 2 * $b);
    }
}
