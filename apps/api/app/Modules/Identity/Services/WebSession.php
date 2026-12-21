<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * Web sign-in state, kept in the encrypted session cookie (ADR-0014). The
 * session id is renewed at every change of sign-in state (no fixation), and
 * a session only works on the web address it was created on.
 */
final readonly class WebSession
{
    private const PENDING = 'uwh.pending_two_factor';

    public const GROUP = 'uwh.group_id';

    public const SETUP_ONLY = 'uwh.two_factor_setup_only';

    private const DEVICE_COOKIE = 'uwh_device';

    private const PENDING_SECONDS = 300;

    public function __construct(private DeviceService $devices, private AuditTrail $audit) {}

    public function login(Request $request, User $user, string $groupId, bool $setupOnly = false): void
    {
        Auth::guard('web')->login($user);
        $session = $request->session();
        $session->regenerate();
        $session->forget(self::PENDING);
        $session->put(self::GROUP, $groupId);
        $session->put(self::SETUP_ONLY, $setupOnly);

        $this->devices->recordSignIn($user, $this->deviceId($request), DeviceService::labelFromUserAgent($request->userAgent()), $request->getHost());
        $this->audit->record('identity.sign_in.succeeded', 'person', $user->id, changes: ['via' => 'web'], actorId: $user->id, actorName: $user->name);
    }

    public function startTwoFactor(Request $request, User $user, string $groupId): void
    {
        $session = $request->session();
        $session->regenerate();
        $session->put(self::PENDING, ['user_id' => $user->id, 'group_id' => $groupId, 'expires_at' => time() + self::PENDING_SECONDS]);
    }

    /** The person waiting for two-step verification in this session, if still valid. */
    public function pendingUser(Request $request, string $groupId): ?User
    {
        $pending = $request->session()->get(self::PENDING);
        if (! is_array($pending) || ($pending['group_id'] ?? null) !== $groupId || ($pending['expires_at'] ?? 0) < time()) {
            return null;
        }

        $user = is_string($pending['user_id'] ?? null) ? User::query()->find($pending['user_id']) : null;

        return $user instanceof User ? $user : null;
    }

    public function logout(Request $request): void
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }

    private function deviceId(Request $request): string
    {
        $id = $request->cookie(self::DEVICE_COOKIE);
        if (is_string($id) && strlen($id) >= 32) {
            return $id;
        }

        $id = Str::random(40);
        Cookie::queue(Cookie::forever(self::DEVICE_COOKIE, $id, '/', null, $request->isSecure(), true, false, 'lax'));

        return $id;
    }
}
