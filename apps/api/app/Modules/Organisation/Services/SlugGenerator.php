<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Turns a company name into a free, valid sub-domain label: `ekasi-it-solutions`.
 */
final class SlugGenerator
{
    /** Labels kept for the platform itself. */
    private const RESERVED = [
        'admin', 'api', 'app', 'auth', 'billing', 'cdn', 'control', 'dashboard', 'docs', 'edge',
        'help', 'hq', 'internal', 'mail', 'partners', 'pay', 'portal', 'root', 'sign-in', 'signin', 'signup', 'sign-up',
        'smtp', 'status', 'support', 'uwh', 'webhooks', 'www',
    ];

    public function generate(string $name, ?string $preferred = null): string
    {
        $base = $this->normalise($preferred ?? $name);
        if ($base === '' || in_array($base, self::RESERVED, true) || strlen($base) < 3) {
            $base = trim('workspace-'.$base, '-');
        }

        $slug = $base;
        for ($attempt = 2; $this->taken($slug); $attempt++) {
            $suffix = $attempt < 10 ? (string) $attempt : Str::lower(Str::random(4));
            $slug = substr($base, 0, 62 - strlen($suffix)).'-'.$suffix;
        }

        return $slug;
    }

    private function normalise(string $value): string
    {
        $slug = Str::slug(Str::ascii($value));

        return trim(substr($slug, 0, 40), '-');
    }

    private function taken(string $slug): bool
    {
        // `groups` is under row-level security, so check the routing table,
        // which holds every group's platform address.
        $host = $slug.'.'.config('uwh.platform_domain');

        return DB::table('domains')->where('host', $host)->exists();
    }
}
