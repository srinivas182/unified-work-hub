<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Http\Requests\PasswordConfirmationInput;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\MobileTokenService;
use App\Modules\Identity\Services\TwoFactorService;
use App\Modules\Identity\Services\WebSession;
use App\Support\Http\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

/** Setting up and managing two-step sign-in. */
final readonly class TwoFactorController
{
    public function __construct(private TwoFactorService $twoFactor) {}

    /**
     * Start setting up two-step sign-in.
     *
     * Returns a QR code to scan with an authenticator app, and the secret to
     * type in if scanning isn't possible.
     *
     * @response array{data: array{secret: string, otpauth_uri: string, qr_svg: string}}
     */
    public function store(Request $request): JsonResponse
    {
        $user = self::user($request);
        if ($user->hasTwoFactor()) {
            throw new ProblemException(409, 'two-factor-already-on', 'Already set up', 'Two-step sign-in is already on. Turn it off first to set it up again.');
        }

        return response()->json(['data' => $this->twoFactor->begin($user)]);
    }

    /**
     * Confirm two-step sign-in.
     *
     * Returns recovery codes. They are shown only once.
     *
     * @response array{data: array{recovery_codes: list<string>}}
     */
    public function confirm(Request $request): JsonResponse
    {
        $request->validate(['code' => ['required', 'string', 'digits:6']]);
        $user = self::user($request);

        $codes = $this->twoFactor->confirm($user, $request->string('code')->value())
            ?? throw new ProblemException(422, 'two-factor-code-wrong', 'That code didn’t work', 'Check your authenticator app and enter the newest code.');

        $this->liftSetupRestriction($request, $user);
        app(AuditTrail::class)->record('identity.two_factor.enabled', 'person', $user->id);

        return response()->json(['data' => ['recovery_codes' => $codes]]);
    }

    /** Turn off two-step sign-in. */
    public function destroy(PasswordConfirmationInput $request): JsonResponse
    {
        $user = self::user($request);
        $this->twoFactor->disable($user);
        app(AuditTrail::class)->record('identity.two_factor.disabled', 'person', $user->id);

        return response()->json(['status' => 'two_factor_off']);
    }

    /**
     * New recovery codes.
     *
     * The old ones stop working.
     *
     * @response array{data: array{recovery_codes: list<string>}}
     */
    public function recoveryCodes(PasswordConfirmationInput $request): JsonResponse
    {
        $user = self::user($request);
        if (! $user->hasTwoFactor()) {
            throw new ProblemException(409, 'two-factor-off', 'Two-step sign-in is off', 'Set up two-step sign-in first.');
        }

        return response()->json(['data' => ['recovery_codes' => $this->twoFactor->regenerateRecoveryCodes($user)]]);
    }

    /** After set-up, a set-up-only session or token becomes a full one. */
    private function liftSetupRestriction(Request $request, User $user): void
    {
        $token = $user->currentAccessToken();
        if ($token instanceof PersonalAccessToken) {
            $token->forceFill(['abilities' => array_values(array_diff($token->abilities ?? [], [MobileTokenService::ABILITY_SETUP_ONLY]))])->save();

            return;
        }

        $request->session()->put(WebSession::SETUP_ONLY, false);
        $request->session()->regenerate();
    }

    private static function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
