<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

/**
 * Links to pages of the web app, which is served from each workspace's own
 * web address (ADR-0014).
 */
final class WebUrl
{
    /**
     * @param  array<string, string>  $query
     */
    public static function to(string $host, string $path, array $query = []): string
    {
        $scheme = (string) config('uwh.web.scheme', 'https');
        $port = config('uwh.web.port');
        $authority = $host.(is_numeric($port) ? ':'.$port : '');
        $url = $scheme.'://'.$authority.'/'.ltrim($path, '/');

        return $query === [] ? $url : $url.'?'.http_build_query($query);
    }

    public static function sharedHost(): string
    {
        return 'app.'.config('uwh.platform_domain');
    }
}
