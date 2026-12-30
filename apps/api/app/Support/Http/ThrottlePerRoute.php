<?php

declare(strict_types=1);

namespace App\Support\Http;

use Illuminate\Routing\Middleware\ThrottleRequests;

/**
 * `throttle:N,M` counted per route, not per person (or address) across the whole API.
 *
 * Laravel's plain limits key only on the user, or on the address for visitors, so every route
 * with a plain limit shared one counter: six sign-ins from an office's one address used up the
 * public help form's 6 in 10 minutes, and a busy user could hit a 3-an-hour limit by working
 * elsewhere. Each route now has its own counter (found by the whole-story test, 30 Dec 2026).
 * Named limiters (throttle:api, throttle:signing…) are unchanged.
 */
final class ThrottlePerRoute extends ThrottleRequests
{
    protected function resolveRequestSignature($request)
    {
        $who = parent::resolveRequestSignature($request);
        $route = $request->route();
        $which = $route === null ? '' : ($route->getName() ?? implode('|', $route->methods()).' '.$route->uri());

        return hash('sha256', $who.'|'.$which);
    }
}
