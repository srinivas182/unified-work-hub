<?php

declare(strict_types=1);

namespace App\Support\Http;

use App\Support\Security\RecentAuth;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route middleware `recent-auth`: the action needs a fresh "confirm it's
 * you" (Sprint 54A-2, ADR-0151). The app asks, then repeats the request.
 */
final class RequireRecentAuth
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        RecentAuth::require($request);

        return $next($request);
    }
}
