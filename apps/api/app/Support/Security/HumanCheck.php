<?php

declare(strict_types=1);

namespace App\Support\Security;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Cloudflare Turnstile: a check that a person, not a bot, is there, usually
 * with nothing to click (Sprint 54A, ADR-0150). HQ sets the keys (Platform
 * keys → Human check). Without keys nothing is asked; the limits still apply.
 */
final class HumanCheck
{
    public const VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    public static function siteKey(): ?string
    {
        $key = (string) config('uwh.human_check.site_key');

        return $key !== '' && (string) config('uwh.human_check.secret') !== '' ? $key : null;
    }

    public static function enabled(): bool
    {
        return self::siteKey() !== null;
    }

    /** Whether the token proves a person. Cloudflare unreachable: let it through and log it; the limits still hold. */
    public static function passes(?string $token, string $ip): bool
    {
        if (! self::enabled()) {
            return true;
        }
        if ($token === null || $token === '' || strlen($token) > 2048) {
            return false;
        }
        try {
            $r = Http::asForm()->timeout(5)->post(self::VERIFY_URL, ['secret' => (string) config('uwh.human_check.secret'), 'response' => $token, 'remoteip' => $ip]);

            return $r->json('success') === true;
        } catch (ConnectionException $e) {
            Log::warning('Human check unreachable; let through.', ['error' => $e->getMessage()]);

            return true;
        }
    }
}
