<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

/**
 * Normalises what a person types to identify themselves: an email address or
 * a South African cell number (0821234567, +27 82 123 4567 -> +27821234567).
 */
final readonly class Identifier
{
    private function __construct(public string $type, public string $value) {}

    public static function parse(string $input): ?self
    {
        $input = trim($input);

        if (str_contains($input, '@')) {
            $email = mb_strtolower($input);

            return filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? new self('email', $email) : null;
        }

        $phone = self::normalisePhone($input);

        return $phone !== null ? new self('phone', $phone) : null;
    }

    public static function normalisePhone(string $input): ?string
    {
        $digits = preg_replace('/[\s\-().]/', '', $input) ?? '';

        if (preg_match('/^0([6-8]\d{8})$/', $digits, $m) === 1) {
            return '+27'.$m[1];
        }
        if (preg_match('/^(?:\+|00)27([6-8]\d{8})$/', $digits, $m) === 1) {
            return '+27'.$m[1];
        }
        // Other countries: accept E.164 as given.
        if (preg_match('/^\+[1-9]\d{7,14}$/', $digits) === 1) {
            return $digits;
        }

        return null;
    }

    /** Stable key for rate limits that does not store the identifier itself. */
    public function throttleKey(): string
    {
        return hash('sha256', $this->type.':'.$this->value);
    }
}
