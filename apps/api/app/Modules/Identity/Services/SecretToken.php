<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

/**
 * High-entropy single-use secrets. Only the SHA-256 hash is ever stored; the
 * plain value goes to the person once (in an email, a link or a response).
 */
final class SecretToken
{
    /** @param positive-int $bytes */
    public static function generate(int $bytes = 32): string
    {
        return rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '=');
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /** Six-digit code for typing on a phone. */
    public static function code(): string
    {
        return str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);
    }
}
