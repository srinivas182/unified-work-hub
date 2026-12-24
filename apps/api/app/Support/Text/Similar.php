<?php

declare(strict_types=1);

namespace App\Support\Text;

/**
 * How alike two ideas are, by their words (Sprint 30C): common words are
 * ignored and plurals folded, so "Export invoices to Excel" and "exporting
 * an invoice to excel" match. Score 0 to 1.
 */
final class Similar
{
    public const THRESHOLD = 0.5;

    private const SKIP = ['a', 'an', 'the', 'to', 'for', 'of', 'and', 'or', 'in', 'on', 'with', 'my', 'our', 'be', 'can', 'please', 'it', 'is', 'we', 'i', 'want', 'would', 'like', 'able', 'add', 'option', 'way', 'when', 'from', 'by', 'at', 'should', 'do', 'does', 'you', 'your', 'there', 'are', 'this', 'that', 'how', 'what', 'which', 'any', 'available', 'have', 'has', 'get', 'me', 'us', 'need'];

    /** @return list<string> */
    public static function words(string $text): array
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $out = [];
        foreach ($words as $w) {
            if (mb_strlen($w) < 2 || in_array($w, self::SKIP, true)) {
                continue;
            }
            if (mb_strlen($w) > 4) {
                $w = (string) preg_replace('/(ing|ed|es|s)$/u', '', $w);
            } elseif (mb_strlen($w) > 3) {
                $w = (string) preg_replace('/s$/u', '', $w);
            }
            if ($w !== '') {
                $out[$w] = true;
            }
        }

        return array_keys($out);
    }

    public static function score(string $a, string $b): float
    {
        $x = self::words($a);
        $y = self::words($b);
        if ($x === [] || $y === []) {
            return 0.0;
        }
        $common = count(array_intersect($x, $y));

        return $common / min(count($x), count($y)) * (2 * $common / (count($x) + count($y))) ** 0.5;
    }
}
