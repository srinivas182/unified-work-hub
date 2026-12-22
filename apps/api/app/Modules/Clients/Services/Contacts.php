<?php

declare(strict_types=1);

namespace App\Modules\Clients\Services;

/** Email addresses and cell numbers in one form, so the same person is found every time. */
final class Contacts
{
    public static function email(?string $email): ?string
    {
        $email = $email === null ? '' : mb_strtolower(trim($email));

        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : null;
    }

    /** South African numbers become +27…; other numbers keep their country code. */
    public static function phone(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';
        if ($digits === '') {
            return null;
        }
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        } elseif (str_starts_with($digits, '0') && strlen($digits) === 10) {
            $digits = '27'.substr($digits, 1);
        }

        return strlen($digits) >= 9 && strlen($digits) <= 15 ? '+'.$digits : null;
    }

    /**
     * @param  list<mixed>  $values
     * @return list<string>
     */
    public static function emails(array $values): array
    {
        return array_values(array_unique(array_filter(array_map(fn (mixed $v): ?string => is_string($v) ? self::email($v) : null, $values))));
    }

    /**
     * @param  list<mixed>  $values
     * @return list<string>
     */
    public static function phones(array $values): array
    {
        return array_values(array_unique(array_filter(array_map(fn (mixed $v): ?string => is_string($v) ? self::phone($v) : null, $values))));
    }
}
