<?php

declare(strict_types=1);

namespace App\Modules\Workflows\Engine;

/** Evaluates {field, op, value} tests against the run's facts (job.*, event.*). */
final class Conditions
{
    /**
     * @param  array<array-key, mixed>  $conditions
     * @param  array<string, mixed>  $facts  flattened ("job.priority" => "urgent")
     */
    public static function match(array $conditions, array $facts, string $mode = 'all'): bool
    {
        if ($conditions === []) {
            return true;
        }
        $results = array_map(fn (mixed $c): bool => is_array($c) && self::test($c, $facts), array_values($conditions));

        return $mode === 'any' ? in_array(true, $results, true) : ! in_array(false, $results, true);
    }

    /**
     * @param  array<array-key, mixed>  $c
     * @param  array<string, mixed>  $facts
     */
    public static function test(array $c, array $facts): bool
    {
        $actual = $facts[(string) $c['field']] ?? null;
        $value = $c['value'] ?? null;
        $num = fn (mixed $v): ?float => is_numeric($v) ? (float) $v : null;
        $list = fn (mixed $v): array => array_map(fn (mixed $x): string => strtolower((string) (is_scalar($x) ? $x : '')), is_array($v) ? $v : [$v]);
        $str = strtolower(is_scalar($actual) ? (string) $actual : '');

        return match ((string) $c['op']) {
            'is' => $str === strtolower(is_scalar($value) ? (string) $value : ''),
            'is_not' => $str !== strtolower(is_scalar($value) ? (string) $value : ''),
            'in' => in_array($str, $list($value), true),
            'not_in' => ! in_array($str, $list($value), true),
            'contains' => is_scalar($value) && (string) $value !== '' && str_contains($str, strtolower((string) $value)),
            'gt' => $num($actual) !== null && $num($value) !== null && $num($actual) > $num($value),
            'gte' => $num($actual) !== null && $num($value) !== null && $num($actual) >= $num($value),
            'lt' => $num($actual) !== null && $num($value) !== null && $num($actual) < $num($value),
            'lte' => $num($actual) !== null && $num($value) !== null && $num($actual) <= $num($value),
            'is_empty' => $actual === null || $actual === '' || $actual === [],
            'is_not_empty' => ! ($actual === null || $actual === '' || $actual === []),
            default => false,
        };
    }

    /**
     * Fills {{job.reference}}-style placeholders from the facts; unknown ones become empty.
     *
     * @param  array<string, mixed>  $facts
     */
    public static function fill(string $text, array $facts): string
    {
        return (string) preg_replace_callback('/\{\{\s*([a-z0-9_.]+)\s*\}\}/i', function (array $m) use ($facts): string {
            $v = $facts[$m[1]] ?? '';

            return is_scalar($v) ? (string) $v : '';
        }, $text);
    }
}
