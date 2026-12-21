<?php

declare(strict_types=1);

namespace App\Support\OAuth;

/**
 * Microsoft and Google send the browser back to one registered address on
 * the shared app host. The state is "{workspace slug}~{token}"; the relay
 * only bounces the browser to that workspace's own callback, where the
 * token is checked (issued there, to the same person, recently, once).
 */
final class OAuthRelay
{
    /**
     * @param  string  $callbackPath  e.g. "inbox/oauth/callback"
     * @param  array<array-key, mixed>  $query
     */
    public static function target(string $state, array $query, string $callbackPath): ?string
    {
        if (preg_match('/^([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)~[A-Za-z0-9]{40}$/', $state, $m) !== 1) {
            return null;
        }
        $scheme = (string) config('uwh.web.scheme', 'https');
        $port = config('uwh.web.port');
        $host = $m[1].'.'.config('uwh.platform_domain');

        return $scheme.'://'.$host.(is_numeric($port) ? ':'.$port : '').'/api/v1/'.ltrim($callbackPath, '/').'?'.http_build_query(array_filter([
            'state' => $state,
            'code' => is_string($query['code'] ?? null) ? $query['code'] : null,
            'error' => is_string($query['error'] ?? null) ? mb_substr($query['error'], 0, 100) : null,
        ]));
    }
}
