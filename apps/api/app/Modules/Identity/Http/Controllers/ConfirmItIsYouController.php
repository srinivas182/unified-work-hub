<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Models\Passkey;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\PasskeyService;
use App\Modules\Identity\Services\TwoFactorService;
use App\Support\Features\FeatureFlags;
use App\Support\Http\ProblemException;
use App\Support\Security\RecentAuth;
use App\Support\Security\SecurityAlerts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * "Confirm it's you" before risky actions (Sprint 54A-2, ADR-0151): your
 * password, a two-step code or a passkey, good for ten minutes on this
 * device only.
 */
final readonly class ConfirmItIsYouController
{
    private const MAX_TRIES = 5;

    public function __construct(private TwoFactorService $twoFactor, private PasskeyService $passkeys, private AuditTrail $audit) {}

    /**
     * Ways you can confirm it's you here, and whether you already have.
     *
     * @response array{data: array{confirmed: bool, minutes: int, methods: array{password: bool, code: bool, passkey: bool}}}
     */
    public function show(Request $request): JsonResponse
    {
        $user = self::user($request);

        return response()->json(['data' => [
            'confirmed' => RecentAuth::confirmed($request),
            'minutes' => RecentAuth::MINUTES,
            'methods' => $this->methods($request, $user),
        ]]);
    }

    /**
     * Start confirming with a passkey.
     *
     * @response array{data: array{ticket: string, options: array<string, mixed>}}
     */
    public function passkeyOptions(Request $request): JsonResponse
    {
        if (! $this->methods($request, self::user($request))['passkey']) {
            throw new ProblemException(404, 'not-found', 'No passkey here', 'You don’t have a passkey for this address. Use your password or a code.');
        }

        return response()->json(['data' => $this->passkeys->signInOptions($request->getHost())]);
    }

    /**
     * Confirm it's you.
     *
     * Send one of: `password`; `code` (authenticator or recovery code); or
     * `ticket` with the passkey `credential`.
     *
     * @response array{status: string, minutes: int}
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'password' => ['nullable', 'string', 'max:128'],
            'code' => ['nullable', 'string', 'max:24'],
            'ticket' => ['nullable', 'string', 'max:64'],
            'credential' => ['nullable', 'array'],
        ]);
        $user = self::user($request);
        $key = 'confirm-it-is-you:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, self::MAX_TRIES)) {
            SecurityAlerts::raise('confirm.locked', 'high', '“Confirm it’s you” locked after repeated wrong answers: a session may be in the wrong hands', ['user' => $user->id]);
            throw ProblemException::tooManyAttempts(RateLimiter::availableIn($key));
        }

        $method = null;
        if (isset($data['password']) && is_string($data['password'])) {
            $method = Hash::check($data['password'], $user->password) ? 'password' : null;
        } elseif (isset($data['code']) && is_string($data['code'])) {
            $method = $user->hasTwoFactor() && $this->twoFactor->verify($user, trim($data['code'])) ? 'code' : null;
        } elseif (isset($data['ticket'], $data['credential']) && is_string($data['ticket']) && is_array($data['credential'])) {
            /** @var array<string, mixed> $credential */
            $credential = $data['credential'];
            $who = $this->passkeys->signIn($data['ticket'], $credential, $request->getHost());
            $method = $who !== null && $who->id === $user->id ? 'passkey' : null;
        }

        if ($method === null) {
            RateLimiter::hit($key, 900);
            $this->audit->record('identity.confirm.failed', 'person', $user->id, actorId: $user->id, actorName: $user->name);
            throw new ProblemException(422, 'confirm-failed', 'That didn’t work', 'Check what you entered and try again.');
        }

        RateLimiter::clear($key);
        RecentAuth::mark($request);
        $this->audit->record('identity.confirm.succeeded', 'person', $user->id, changes: ['method' => $method], actorId: $user->id, actorName: $user->name);

        return response()->json(['status' => 'confirmed', 'minutes' => RecentAuth::MINUTES]);
    }

    /** @return array{password: bool, code: bool, passkey: bool} */
    private function methods(Request $request, User $user): array
    {
        $groupId = $request->attributes->get('uwh.group_id');
        $passkeysOn = is_string($groupId) && FeatureFlags::activeForGroup(FeatureFlags::PASSKEYS, $groupId);

        return [
            'password' => $user->password !== '',
            'code' => $user->hasTwoFactor(),
            'passkey' => $passkeysOn && Passkey::query()->where('user_id', $user->id)->where('rp_id', $request->getHost())->whereNotNull('record')->exists(),
        ];
    }

    private static function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
