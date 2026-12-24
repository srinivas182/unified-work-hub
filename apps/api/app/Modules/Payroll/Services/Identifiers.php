<?php

declare(strict_types=1);

namespace App\Modules\Payroll\Services;

use Carbon\CarbonImmutable;

/**
 * South African identifiers on a payroll (Sprint 37A): ID numbers and income
 * tax numbers both end in a Luhn check digit, and an ID number starts with the
 * date of birth (YYMMDD).
 */
final class Identifiers
{
    public static function luhn(string $digits): bool
    {
        $sum = 0;
        $double = false;
        for ($i = strlen($digits) - 1; $i >= 0; $i--) {
            $d = (int) $digits[$i];
            if ($double) {
                $d *= 2;
                if ($d > 9) {
                    $d -= 9;
                }
            }
            $sum += $d;
            $double = ! $double;
        }

        return $sum % 10 === 0;
    }

    /** A South African ID number: 13 digits, a real date of birth, citizenship 0–2, and the check digit. */
    public static function idNumber(string $value): bool
    {
        return preg_match('/^\d{13}$/', $value) === 1 && self::birthDate($value) !== null && in_array($value[10], ['0', '1', '2'], true) && self::luhn($value);
    }

    /** The date of birth in an ID number; the century is the one that makes the person no older than 100 today. */
    public static function birthDate(string $idNumber, ?CarbonImmutable $today = null): ?string
    {
        $today ??= CarbonImmutable::today();
        $yy = (int) substr($idNumber, 0, 2);
        $mm = (int) substr($idNumber, 2, 2);
        $dd = (int) substr($idNumber, 4, 2);
        $year = 2000 + $yy > $today->year ? 1900 + $yy : 2000 + $yy;
        if (! checkdate($mm, $dd, $year)) {
            return null;
        }

        return sprintf('%04d-%02d-%02d', $year, $mm, $dd);
    }

    /** An income tax number: 10 digits starting with 0, 1, 2, 3 or 9, and the check digit. */
    public static function taxNumber(string $value): bool
    {
        return preg_match('/^[01239]\d{9}$/', $value) === 1 && self::luhn($value);
    }
}
