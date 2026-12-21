<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use JsonException;

/**
 * The signed tenant header the edge (Cloudflare Worker) adds to every request
 * it forwards to a cell (ADR-0016). Format:
 *
 *     v1.<base64url(JSON payload)>.<base64url(HMAC-SHA-256 of "v1.<payload>")>
 *
 * Payload: {"g": group id, "h": web address, "c": cell id, "exp": unix time}.
 * The same format is implemented in apps/edge and checked against the shared
 * test vector in docs/architecture/edge-header.md.
 */
final readonly class EdgeTenantHeader
{
    private function __construct(
        public string $groupId,
        public string $host,
        public string $cell,
        public int $expiresAt,
    ) {}

    public static function sign(string $groupId, string $host, string $cell, int $expiresAt, string $key): string
    {
        $payload = self::base64UrlEncode(json_encode(
            ['g' => $groupId, 'h' => strtolower($host), 'c' => $cell, 'exp' => $expiresAt],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES,
        ));

        return 'v1.'.$payload.'.'.self::base64UrlEncode(hash_hmac('sha256', 'v1.'.$payload, $key, true));
    }

    /**
     * Verifies the signature and freshness. Returns null for anything invalid.
     */
    public static function verify(string $header, string $key, int $now, int $maxAgeSeconds): ?self
    {
        $parts = explode('.', $header);
        if (count($parts) !== 3 || $parts[0] !== 'v1') {
            return null;
        }

        $expected = self::base64UrlEncode(hash_hmac('sha256', 'v1.'.$parts[1], $key, true));
        if (! hash_equals($expected, $parts[2])) {
            return null;
        }

        try {
            $data = json_decode(self::base64UrlDecode($parts[1]), true, 4, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        if (! is_array($data) || ! is_string($data['g'] ?? null) || ! is_string($data['h'] ?? null)
            || ! is_string($data['c'] ?? null) || ! is_int($data['exp'] ?? null)) {
            return null;
        }

        // Expired, or valid for implausibly long (a leaked header must not live forever).
        if ($data['exp'] < $now || $data['exp'] > $now + $maxAgeSeconds) {
            return null;
        }

        return new self($data['g'], $data['h'], $data['c'], $data['exp']);
    }

    private static function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private static function base64UrlDecode(string $value): string
    {
        return (string) base64_decode(strtr($value, '-_', '+/'), true);
    }
}
