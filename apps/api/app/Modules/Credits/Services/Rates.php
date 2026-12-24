<?php

declare(strict_types=1);

namespace App\Modules\Credits\Services;

/**
 * What one delivered WhatsApp message costs from credit, in cents, before VAT
 * (Sprint 29D). Set in HQ → Platform keys → WhatsApp prices, following Meta's
 * rate card for South African numbers and for other countries.
 */
final class Rates
{
    public const CATEGORIES = ['marketing', 'utility', 'authentication', 'service'];

    public static function market(string $phone): string
    {
        $digits = ltrim((string) preg_replace('/\D/', '', $phone), '0');

        return str_starts_with($digits, '27') ? 'ZA' : 'XX';
    }

    public static function cents(string $category, string $market): int
    {
        $category = in_array($category, self::CATEGORIES, true) ? $category : 'marketing';
        $value = (string) config('uwh.credits.prices.'.($market === 'ZA' ? 'za' : 'other').'.'.$category, '0');

        return (int) round(((float) str_replace(',', '.', $value)) * 100);
    }

    /** @return array<string, array<string, int>> */
    public static function card(): array
    {
        $out = [];
        foreach (['ZA', 'XX'] as $m) {
            foreach (self::CATEGORIES as $c) {
                $out[$m][$c] = self::cents($c, $m);
            }
        }

        return $out;
    }
}
