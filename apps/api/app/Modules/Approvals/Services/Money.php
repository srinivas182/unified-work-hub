<?php

declare(strict_types=1);

namespace App\Modules\Approvals\Services;

/** "R185 000,00" (South African style, matching the web app's en-ZA format). */
final class Money
{
    public static function format(?int $minor, string $currency = 'ZAR'): string
    {
        if ($minor === null) {
            return '';
        }
        $symbol = $currency === 'ZAR' ? 'R' : $currency.' ';
        $sign = $minor < 0 ? '-' : '';

        return $sign.$symbol.number_format(abs($minor) / 100, 2, ',', ' ');
    }
}
