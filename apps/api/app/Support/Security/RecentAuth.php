<?php

declare(strict_types=1);

namespace App\Support\Security;

use App\Support\Http\ProblemException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * "Confirm it's you" before risky actions (Sprint 54A-2, ADR-0151).
 *
 * Someone who walks up to an unlocked laptop, or steals a session cookie or
 * a phone's access token, could otherwise change where salaries are paid,
 * give themselves more rights or export everything. So those actions need a
 * fresh password, two-step code or passkey from the last ten minutes.
 *
 * The confirmation belongs to this one session or phone token, never to the
 * person, so confirming on one device doesn't open another. Requests made with
 * a developer API key can't confirm, so these actions need a person.
 */
final class RecentAuth
{
    public const MINUTES = 10;

    public const PROBLEM = 'confirm-it-is-you';

    private const SESSION_KEY = 'auth.recent_at';

    /** Whether this session or token confirmed in the last ten minutes. */
    public static function confirmed(Request $request): bool
    {
        $at = match (self::where($request)) {
            'token' => Cache::get(self::tokenKey($request)),
            'session' => $request->session()->get(self::SESSION_KEY),
            default => null,
        };

        return is_int($at) && $at > now()->subMinutes(self::MINUTES)->getTimestamp();
    }

    /** Records a confirmation for this session or token. */
    public static function mark(Request $request): void
    {
        match (self::where($request)) {
            'token' => Cache::put(self::tokenKey($request), now()->getTimestamp(), now()->addMinutes(self::MINUTES)),
            'session' => $request->session()->put(self::SESSION_KEY, now()->getTimestamp()),
            default => null,
        };
    }

    /** Stops the request unless it confirmed recently. */
    public static function require(Request $request): void
    {
        if ($request->attributes->get(ApiKeyCaller::ATTRIBUTE) instanceof ApiKeyCaller) {
            throw new ProblemException(403, 'needs-a-person', 'A person needs to do this',
                'For safety, this can’t be done with a developer key. Sign in and do it in the app.');
        }
        if (config('uwh.identity.recent_auth', true) !== false && ! self::confirmed($request)) {
            throw new ProblemException(403, self::PROBLEM, 'Confirm it’s you',
                'For your safety, confirm it’s you before doing this. You won’t be asked again for '.self::MINUTES.' minutes.',
                ['minutes' => self::MINUTES]);
        }
    }

    /** A phone's bearer token, or the browser session; null when there's neither. */
    private static function where(Request $request): ?string
    {
        $bearer = $request->bearerToken();
        if (is_string($bearer) && $bearer !== '') {
            return 'token';
        }

        return $request->hasSession() ? 'session' : null;
    }

    private static function tokenKey(Request $request): string
    {
        $user = $request->user();
        $id = is_object($user) && method_exists($user, 'getAuthIdentifier') ? (string) $user->getAuthIdentifier() : '';

        return 'recent-auth:'.hash('sha256', $id.'|'.$request->bearerToken());
    }
}
