<?php

declare(strict_types=1);

namespace App\Modules\Hq\Services\Partners;

/** Addresses for the partner portal and partners' referral links (Sprint 46A). */
final readonly class PartnerLinks
{
    public function portal(string $path = ''): string
    {
        return self::web('partners.'.config('uwh.platform_domain'), $path);
    }

    /** The sign-up page with the partner's code, for them to share. */
    public function signUp(string $code): string
    {
        return self::web('app.'.config('uwh.platform_domain'), 'sign-up').'?'.http_build_query(['ref' => $code]);
    }

    private static function web(string $host, string $path): string
    {
        $port = config('uwh.web.port');

        return (string) config('uwh.web.scheme', 'https').'://'.$host.(is_numeric($port) ? ':'.$port : '').'/'.ltrim($path, '/');
    }
}
