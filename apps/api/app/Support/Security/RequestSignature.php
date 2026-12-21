<?php

declare(strict_types=1);

namespace App\Support\Security;

use Illuminate\Support\Str;

/**
 * HMAC-SHA-256 signatures for requests between cells, the control plane and
 * the edge. The signature covers the method, path and query, timestamp, a
 * single-use nonce and a hash of the body, so a request can't be altered or
 * replayed.
 */
final class RequestSignature
{
    public const HEADER_KEY_ID = 'X-UWH-Key-Id';

    public const HEADER_TIMESTAMP = 'X-UWH-Timestamp';

    public const HEADER_NONCE = 'X-UWH-Nonce';

    public const HEADER_SIGNATURE = 'X-UWH-Signature';

    public const MAX_AGE_SECONDS = 300;

    public static function compute(string $method, string $pathWithQuery, string $body, int $timestamp, string $nonce, string $key): string
    {
        $canonical = implode("\n", [
            strtoupper($method),
            '/'.ltrim($pathWithQuery, '/'),
            (string) $timestamp,
            $nonce,
            hash('sha256', $body),
        ]);

        return hash_hmac('sha256', $canonical, $key);
    }

    /**
     * Headers to attach to an outgoing request.
     *
     * @return array<string, string>
     */
    public static function headers(string $keyId, string $key, string $method, string $pathWithQuery, string $body, ?int $timestamp = null): array
    {
        $timestamp ??= time();
        $nonce = Str::random(32);

        return [
            self::HEADER_KEY_ID => $keyId,
            self::HEADER_TIMESTAMP => (string) $timestamp,
            self::HEADER_NONCE => $nonce,
            self::HEADER_SIGNATURE => self::compute($method, $pathWithQuery, $body, $timestamp, $nonce, $key),
        ];
    }
}
