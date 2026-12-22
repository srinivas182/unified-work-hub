<?php

declare(strict_types=1);

namespace App\Modules\Work\Services;

use App\Support\Http\ProblemException;

/**
 * Custom fields on a job type (forms are data, ADR-0008). Types: text,
 * long_text, number, money (stored in cents), date, select, checkbox, phone,
 * email. Values are checked against the type's fields on every save.
 */
final class CustomFields
{
    public const TYPES = ['text', 'long_text', 'number', 'money', 'date', 'select', 'checkbox', 'phone', 'email'];

    /**
     * @param  array<array-key, mixed>  $fields
     * @return list<array{key: string, label: string, type: string, required: bool, options?: list<string>, help?: string}>
     */
    public static function definitions(array $fields): array
    {
        if (count($fields) > 30) {
            throw self::invalid('fields', 'A job type can have up to 30 fields.');
        }
        $out = [];
        $keys = [];
        foreach (array_values($fields) as $i => $f) {
            $key = is_array($f) ? (string) ($f['key'] ?? '') : '';
            $label = is_array($f) ? trim(strip_tags((string) ($f['label'] ?? ''))) : '';
            $type = is_array($f) ? (string) ($f['type'] ?? '') : '';
            if (preg_match('/^[a-z][a-z0-9_]{0,39}$/', $key) !== 1 || in_array($key, $keys, true)) {
                throw self::invalid("fields.{$i}.key", 'Each field needs a different short name (lowercase letters, numbers and _).');
            }
            if ($label === '' || mb_strlen($label) > 60 || ! in_array($type, self::TYPES, true)) {
                throw self::invalid("fields.{$i}", 'Each field needs a label and a type.');
            }
            $def = ['key' => $key, 'label' => $label, 'type' => $type, 'required' => (bool) ($f['required'] ?? false)];
            if ($type === 'select') {
                $options = array_values(array_unique(array_filter(array_map(fn (mixed $o): string => trim(strip_tags(is_scalar($o) ? (string) $o : '')), (array) ($f['options'] ?? [])))));
                if ($options === [] || count($options) > 50) {
                    throw self::invalid("fields.{$i}.options", 'A choice field needs between 1 and 50 options.');
                }
                $def['options'] = $options;
            }
            if (isset($f['help']) && is_string($f['help']) && trim($f['help']) !== '') {
                $def['help'] = mb_substr(trim(strip_tags($f['help'])), 0, 200);
            }
            $keys[] = $key;
            $out[] = $def;
        }

        return $out;
    }

    /**
     * Checks and normalises values. Unknown keys are refused; on create, required fields must be filled.
     *
     * @param  list<array{key: string, label: string, type: string, required: bool, options?: list<string>}>  $fields
     * @param  array<array-key, mixed>  $values
     * @param  array<string, mixed>  $current
     * @return array<string, mixed>
     */
    public static function clean(array $fields, array $values, array $current = [], bool $creating = false): array
    {
        $byKey = [];
        foreach ($fields as $f) {
            $byKey[$f['key']] = $f;
        }
        $out = $current;
        foreach ($values as $key => $value) {
            $f = $byKey[(string) $key] ?? throw self::invalid("custom_fields.{$key}", 'This job type has no field like that.');
            $out[$f['key']] = self::value($f, $value);
        }
        foreach ($byKey as $key => $f) {
            if (($creating || array_key_exists($key, $values)) && $f['required'] && in_array($out[$key] ?? null, [null, '', []], true)) {
                throw self::invalid("custom_fields.{$key}", "{$f['label']} is needed.");
            }
        }

        return array_filter($out, fn (mixed $v): bool => $v !== null);
    }

    /**
     * Values for workflow rules: money in rand (rules are written in rand), the rest as stored.
     *
     * @param  list<array{key: string, type: string}>  $fields
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public static function forRules(array $fields, array $values): array
    {
        foreach ($fields as $f) {
            if ($f['type'] === 'money' && is_int($values[$f['key']] ?? null)) {
                $values[$f['key']] = $values[$f['key']] / 100;
            }
        }

        return $values;
    }

    /** @param array{key: string, label: string, type: string, required: bool, options?: list<string>} $f */
    private static function value(array $f, mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }
        $bad = fn (string $why) => throw self::invalid("custom_fields.{$f['key']}", "{$f['label']}: {$why}");

        return match ($f['type']) {
            'text', 'phone' => is_scalar($value) && mb_strlen((string) $value) <= 300 ? trim(strip_tags((string) $value)) : $bad('too long.'),
            'long_text' => is_scalar($value) && mb_strlen((string) $value) <= 5000 ? trim(strip_tags((string) $value)) : $bad('too long.'),
            'email' => is_string($value) && filter_var($value, FILTER_VALIDATE_EMAIL) !== false ? mb_strtolower($value) : $bad('enter an email address.'),
            'number' => is_numeric($value) ? $value + 0 : $bad('enter a number.'),
            'money' => is_int($value) && $value >= 0 ? $value : $bad('enter an amount in cents.'),
            'date' => is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? $value : $bad('enter a date (YYYY-MM-DD).'),
            'checkbox' => is_bool($value) ? $value : $bad('yes or no.'),
            'select' => is_string($value) && in_array($value, $f['options'] ?? [], true) ? $value : $bad('choose one of the options.'),
            default => $bad('unknown type.'),
        };
    }

    private static function invalid(string $field, string $message): ProblemException
    {
        return new ProblemException(422, 'validation', 'Some details need fixing', $message, ['errors' => [$field => [$message]]]);
    }
}
