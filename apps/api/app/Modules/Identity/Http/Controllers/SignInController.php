<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Data\SignInOutcome;
use App\Modules\Identity\Http\Presenters\AccountPresenter;
use App\Modules\Identity\Http\Requests\SignInInput;
use App\Modules\Identity\Http\Requests\TwoFactorCodeInput;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\HandoffService;
use App\Modules\Identity\Services\SignInService;
use App\Modules\Identity\Services\TwoFactorService;
use App\Modules\Identity\Services\WebSession;
use App\Support\Http\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/** Web sign-in with a session cookie (ADR-0014). */
final readonly class SignInController
{
    public function __construct(private WebSession $session) {}

    /**
     * Sign in (web).
     *
     * @unauthenticated
     *
     * @response array{status: 'signed_in'|'two_factor_required'|'two_factor_setup_required', user?: array<string, mixed>}
     */
    public function store(SignInInput $request, SignInService $signIn): JsonResponse
    {
        $device = $request->cookie('uwh_device');
        $outcome = $signIn->attempt($request->string('identifier')->value(), $request->string('password')->value(), (string) $request->ip(),
            is_string($device) ? $device : null, $request->string('human_check')->value() ?: null, canCheck: true);

        return $this->continueWith($request, $outcome);
    }

    /**
     * Finish two-step sign-in (web).
     *
     * @unauthenticated
     */
    public function twoFactor(TwoFactorCodeInput $request, TwoFactorService $twoFactor): JsonResponse
    {
        $groupId = (string) $request->attributes->get('uwh.group_id');
        $user = $this->session->pendingUser($request, $groupId)
            ?? throw new ProblemException(409, 'two-factor-expired', 'Please sign in again', 'Too much time passed. Sign in again to get a new chance to enter your code.');

        self::verifyCode($twoFactor, $user, $request->string('code')->value());

        $this->session->login($request, $user, $groupId);

        return response()->json(['status' => SignInOutcome::SIGNED_IN, 'user' => AccountPresenter::user($user)]);
    }

    /**
     * Sign in with a handoff code (web).
     *
     * Used once, right after sign-up, on the new web address.
     *
     * @unauthenticated
     */
    public function handoff(Request $request, HandoffService $handoffs, SignInService $signIn): JsonResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:100']]);
        $handoff = $handoffs->redeem($request->string('code')->value(), (string) $request->attributes->get('uwh.group_id'))
            ?? throw new ProblemException(422, 'handoff-failed', 'Please sign in', 'This sign-in link has expired. Sign in with your email and password.');
        $user = $handoff['user'];

        // A company switch carries a session that already passed two-step sign-in.
        $status = $handoff['two_factor_passed'] && $user->hasTwoFactor() ? SignInOutcome::SIGNED_IN : $signIn->nextStep($user);

        return $this->continueWith($request, new SignInOutcome($user, $status));
    }

    /** Sign out (web). */
    public function destroy(Request $request): JsonResponse
    {
        $this->session->logout($request);

        return response()->json(['status' => 'signed_out']);
    }

    private function continueWith(Request $request, SignInOutcome $outcome): JsonResponse
    {
        $groupId = (string) $request->attributes->get('uwh.group_id');

        return match ($outcome->status) {
            SignInOutcome::TWO_FACTOR_REQUIRED => tap(response()->json(['status' => $outcome->status]),
                fn () => $this->session->startTwoFactor($request, $outcome->user, $groupId)),
            default => tap(response()->json(['status' => $outcome->status, 'user' => AccountPresenter::user($outcome->user)]),
                fn () => $this->session->login($request, $outcome->user, $groupId, $outcome->status === SignInOutcome::TWO_FACTOR_SETUP_REQUIRED)),
        };
    }

    /** Five tries per minute per person, then a pause. */
    public static function verifyCode(TwoFactorService $twoFactor, User $user, string $code): void
    {
        $key = 'two-factor:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ProblemException::tooManyAttempts(RateLimiter::availableIn($key));
        }

        if (! $twoFactor->verify($user, $code)) {
            RateLimiter::hit($key, 60);

            throw new ProblemException(422, 'two-factor-code-wrong', 'That code didn’t work',
                'Check your authenticator app and try the newest code, or use one of your recovery codes.');
        }

        RateLimiter::clear($key);
    }
}
