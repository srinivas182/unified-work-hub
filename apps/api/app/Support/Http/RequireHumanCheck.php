<?php

declare(strict_types=1);

namespace App\Support\Http;

use App\Support\Security\HumanCheck;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route middleware `human-check` for public forms (Sprint 54B, ADR-0152):
 * sign-up, demos, the help form and reports. When HQ has set the keys, the
 * form must send a Cloudflare Turnstile token as `human_check`; without it the
 * answer is `human-check` with the site key, and the page shows the check.
 */
final class RequireHumanCheck
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        if (HumanCheck::enabled()) {
            $token = $request->input('human_check');
            if (! HumanCheck::passes(is_string($token) ? $token : null, (string) $request->ip())) {
                throw new ProblemException(422, 'human-check', 'Quick check first',
                    'Please tick the box so we know you’re a person, not a bot.', ['site_key' => HumanCheck::siteKey()]);
            }
        }

        return $next($request);
    }
}
