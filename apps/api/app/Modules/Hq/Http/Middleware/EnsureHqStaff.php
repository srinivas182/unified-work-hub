<?php

declare(strict_types=1);

namespace App\Modules\Hq\Http\Middleware;

use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Services\HqSignIn;
use App\Support\Http\ProblemException;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route middleware `hq`: a signed-in, enabled HQ staff member. Until two-step
 * sign-in is set up, only its set-up and sign-out are reachable. After 30
 * minutes without a request, HQ signs out (Sprint 54A-2, ADR-0151).
 */
final class EnsureHqStaff
{
    public const LAST_SEEN = 'hq.last_seen';

    /** Route names (under api.v1.hq.) reachable before two-step is set up. */
    private const SETUP_ROUTES = ['me', 'sign-out', 'two-factor.*'];

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $staff = Auth::guard('hq')->user();
        if (! $staff instanceof HqStaff || $staff->disabled_at !== null) {
            throw new AuthenticationException;
        }
        $idle = max(1, (int) config('uwh.hq_idle_minutes', 30));
        $lastSeen = $request->session()->get(self::LAST_SEEN);
        if (is_int($lastSeen) && $lastSeen < now()->subMinutes($idle)->getTimestamp()) {
            Auth::guard('hq')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            throw new ProblemException(401, 'hq-idle', 'Signed out to keep HQ safe', "You were signed out after {$idle} minutes without activity. Please sign in again.");
        }
        $request->session()->put(self::LAST_SEEN, now()->getTimestamp());
        Auth::shouldUse('hq');

        if ((bool) $request->session()->get(HqSignIn::SETUP_ONLY, false) && ! $request->routeIs(...array_map(static fn (string $r): string => 'api.v1.hq.'.$r, self::SETUP_ROUTES))) {
            throw new ProblemException(403, 'two-factor-setup-required', 'Set up two-step sign-in first', 'HQ requires two-step sign-in. Set it up to continue.');
        }

        return $next($request);
    }
}
