<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Data\SignInOutcome;
use App\Modules\Identity\Http\Presenters\AccountPresenter;
use App\Modules\Identity\Http\Requests\SignInInput;
use App\Modules\Identity\Http\Requests\TwoFactorCodeInput;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\DeviceService;
use App\Modules\Identity\Services\HandoffService;
use App\Modules\Identity\Services\MobileTokenService;
use App\Modules\Identity\Services\SignInService;
use App\Modules\Identity\Services\TwoFactorService;
use App\Support\Http\ProblemException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use JsonException;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Mobile sign-in with short-lived tokens (ADR-0014). The app keeps tokens in
 * the phone's secure storage.
 */
final readonly class MobileAuthController
{
    private const CHALLENGE_SECONDS = 300;

    public function __construct(
        private MobileTokenService $tokens,
        private DeviceService $devices,
    ) {}

    /**
     * Sign in (mobile).
     *
     * @unauthenticated
     */
    public function signIn(SignInInput $request, SignInService $signIn): JsonResponse
    {
        $outcome = $signIn->attempt($request->string('identifier')->value(), $request->string('password')->value(), (string) $request->ip(),
            $request->string('device_id')->value() ?: null);
        $groupId = (string) $request->attributes->get('uwh.group_id');

        if ($outcome->status === SignInOutcome::TWO_FACTOR_REQUIRED) {
            return response()->json([
                'status' => $outcome->status,
                'challenge_token' => Crypt::encryptString(json_encode(
                    ['u' => $outcome->user->id, 'g' => $groupId, 'exp' => time() + self::CHALLENGE_SECONDS],
                    JSON_THROW_ON_ERROR,
                )),
            ]);
        }

        return $this->signedIn($request, $outcome->user, $groupId, $outcome->status);
    }

    /**
     * Sign in with a handoff code (mobile).
     *
     * Used after signing in with Google or Microsoft in the phone's browser.
     *
     * @unauthenticated
     */
    public function handoff(Request $request, HandoffService $handoffs, SignInService $signIn): JsonResponse
    {
        $request->validate([
            'code' => ['required', 'string', 'max:100'],
            'device_name' => ['required', 'string', 'max:100'],
            'device_id' => ['required', 'string', 'min:32', 'max:100'],
        ]);
        $groupId = (string) $request->attributes->get('uwh.group_id');
        $handoff = $handoffs->redeem($request->string('code')->value(), $groupId)
            ?? throw new ProblemException(422, 'handoff-failed', 'Please sign in', 'This sign-in has expired. Try again, or sign in with your email and password.');
        $user = $handoff['user'];
        $status = $signIn->nextStep($user);

        if ($status === SignInOutcome::TWO_FACTOR_REQUIRED) {
            return response()->json([
                'status' => $status,
                'challenge_token' => Crypt::encryptString(json_encode(
                    ['u' => $user->id, 'g' => $groupId, 'exp' => time() + self::CHALLENGE_SECONDS],
                    JSON_THROW_ON_ERROR,
                )),
            ]);
        }

        return $this->signedIn($request, $user, $groupId, $status);
    }

    /**
     * Finish two-step sign-in (mobile).
     *
     * @unauthenticated
     */
    public function twoFactor(TwoFactorCodeInput $request, TwoFactorService $twoFactor): JsonResponse
    {
        $groupId = (string) $request->attributes->get('uwh.group_id');
        $user = $this->userFromChallenge($request->string('challenge_token')->value(), $groupId);

        SignInController::verifyCode($twoFactor, $user, $request->string('code')->value());

        return $this->signedIn($request, $user, $groupId, SignInOutcome::SIGNED_IN);
    }

    /**
     * Renew tokens (mobile).
     *
     * Each refresh token works once. Using one twice signs that phone out.
     *
     * @unauthenticated
     */
    public function refresh(Request $request): JsonResponse
    {
        $request->validate(['refresh_token' => ['required', 'string', 'max:100']]);

        $pair = $this->tokens->refresh($request->string('refresh_token')->value(), (string) $request->attributes->get('uwh.group_id'))
            ?? throw new ProblemException(401, 'unauthenticated', 'Please sign in', 'Your sign-in has ended. Sign in again.');

        return response()->json(['tokens' => $pair]);
    }

    /** Sign out (mobile). */
    public function signOut(Request $request): JsonResponse
    {
        $user = $request->user();
        $token = $user instanceof User ? $user->currentAccessToken() : null;
        if ($token instanceof PersonalAccessToken) {
            $this->tokens->revokeForAccessToken($token);
        }

        return response()->json(['status' => 'signed_out']);
    }

    private function signedIn(Request $request, User $user, string $groupId, string $status): JsonResponse
    {
        $setupOnly = $status === SignInOutcome::TWO_FACTOR_SETUP_REQUIRED;
        $deviceName = $request->string('device_name')->value();

        $this->devices->recordSignIn($user, $request->string('device_id')->value(), $deviceName, $request->getHost());

        return response()->json([
            'status' => $status,
            'user' => AccountPresenter::user($user),
            'tokens' => $this->tokens->issue($user, $groupId, $deviceName, $setupOnly ? [MobileTokenService::ABILITY_SETUP_ONLY] : []),
        ]);
    }

    private function userFromChallenge(string $challenge, string $groupId): User
    {
        $expired = new ProblemException(409, 'two-factor-expired', 'Please sign in again',
            'Too much time passed. Sign in again to get a new chance to enter your code.');

        try {
            $data = json_decode(Crypt::decryptString($challenge), true, 3, JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            throw $expired;
        }

        if (! is_array($data) || ($data['g'] ?? null) !== $groupId || ! is_int($data['exp'] ?? null) || $data['exp'] < time()) {
            throw $expired;
        }

        $user = is_string($data['u'] ?? null) ? User::query()->find($data['u']) : null;

        return $user instanceof User ? $user : throw $expired;
    }
}
