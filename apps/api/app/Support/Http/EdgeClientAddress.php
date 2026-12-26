<?php

declare(strict_types=1);

namespace App\Support\Http;

use App\Support\Security\SecurityAlerts;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The visitor's real address (Sprint 54A, ADR-0150). The edge worker signs
 * Cloudflare's view of who is calling (X-UWH-Client) and drops any address
 * headers the visitor sent. Here we check the signature and use that address
 * for rate limits, audit records and alerts. Anything else claiming an
 * address (X-Forwarded-For…) is ignored, so a fake address can't dodge limits.
 *
 * In production, requests that didn't come through the edge are refused, so
 * nobody can go round Cloudflare to the cell directly. Internal calls (signed
 * separately) and health checks are let through.
 *
 * Format, matching apps/edge/src/client-header.ts:
 *     v1.<base64url({"ip":…,"exp":…})>.<base64url(HMAC-SHA-256 of "c1.<payload>")>
 */
final class EdgeClientAddress
{
    public const HEADER = 'X-UWH-Client';

    private const PASS = ['internal/*', 'api/v1/health', 'api/v1/health/*', 'up'];

    public function handle(Request $request, Closure $next): Response
    {
        $ip = self::verify($request->headers->get(self::HEADER), (string) config('uwh.edge.key'));
        $request->headers->remove(self::HEADER);
        foreach (['X-Forwarded-For', 'X-Real-IP', 'True-Client-IP', 'Forwarded', 'X-Client-IP'] as $h) {
            $request->headers->remove($h);
        }
        if ($ip !== null) {
            $request->server->set('REMOTE_ADDR', $ip);
        } elseif ((bool) config('uwh.edge.require_client') && ! $request->is(...self::PASS)) {
            SecurityAlerts::raise('edge.bypass', 'high', 'A request tried to reach a server directly, around Cloudflare', ['path' => mb_substr($request->path(), 0, 100)], null);
            throw new ProblemException(403, 'edge-required', 'Not through the front door',
                'This address only answers requests that come through our network.');
        }

        return $next($request);
    }

    /** The signed address, or null when missing, wrong, expired or not an address. */
    public static function verify(?string $header, string $key): ?string
    {
        if ($header === null || $key === '' || substr_count($header, '.') !== 2) {
            return null;
        }
        [$version, $payload, $signature] = explode('.', $header);
        if ($version !== 'v1') {
            return null;
        }
        $expected = self::b64(hash_hmac('sha256', "c1.{$payload}", $key, true));
        if (! hash_equals($expected, $signature)) {
            return null;
        }
        $claims = json_decode((string) base64_decode(strtr($payload, '-_', '+/'), true), true);
        if (! is_array($claims) || ! is_string($claims['ip'] ?? null) || ! is_int($claims['exp'] ?? null) || $claims['exp'] < time()) {
            return null;
        }

        return filter_var($claims['ip'], FILTER_VALIDATE_IP) !== false ? $claims['ip'] : null;
    }

    /** For tests and the local stack: what the edge would send. */
    public static function sign(string $ip, int $expiresAt, string $key): string
    {
        $payload = self::b64((string) json_encode(['ip' => $ip, 'exp' => $expiresAt], JSON_UNESCAPED_SLASHES));

        return "v1.{$payload}.".self::b64(hash_hmac('sha256', "c1.{$payload}", $key, true));
    }

    private static function b64(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
