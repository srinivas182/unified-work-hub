<?php

declare(strict_types=1);

namespace App\Modules\Hq\Services;

use App\Modules\Hq\Http\Middleware\EnsureHqStaff;
use App\Modules\Hq\Models\HqStaff;
use App\Support\Http\ProblemException;
use App\Support\Security\SecurityAlerts;
use App\Support\Security\TestTwoFactorCode;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use PragmaRX\Google2FA\Google2FA;

/**
 * HQ sign-in: email, password and an authenticator code in one step. Staff
 * without two-step yet can only reach its set-up. Every failure gives the
 * same answer and takes about the same time.
 */
final readonly class HqSignIn
{
    public const SETUP_ONLY = 'hq.two_factor_setup_only';

    private const MAX_ATTEMPTS = 5;

    public function __construct(private HqAudit $audit, private Google2FA $google2fa) {}

    public function attempt(Request $request, string $email, string $password, ?string $code): HqStaff
    {
        $key = 'hq-sign-in:'.hash('sha256', mb_strtolower($email)).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            SecurityAlerts::raise('hq.sign_in.locked', 'critical', 'HQ sign-in locked after repeated failures', ['email_hash' => substr(hash('sha256', mb_strtolower($email)), 0, 12)]);
            throw ProblemException::tooManyAttempts(RateLimiter::availableIn($key));
        }

        $staff = HqStaff::query()->whereRaw('lower(email) = ?', [mb_strtolower($email)])->first();
        $ok = Hash::check($password, $staff->password ?? self::dummyHash())
            && $staff !== null && $staff->disabled_at === null
            && (! $staff->hasTwoFactor() || ($code !== null && $this->verify($staff, $code)));

        if (! $ok || $staff === null) {
            RateLimiter::hit($key, 900);
            if ($staff !== null) {
                $this->audit->record('hq.sign_in.failed', 'hq_staff', $staff->id, staff: $staff);
            }
            throw new ProblemException(422, 'sign-in-failed', 'Sign-in didn’t work', 'Check your email, password and authenticator code.');
        }

        RateLimiter::clear($key);
        Auth::guard('hq')->login($staff);
        $request->session()->regenerate();
        $request->session()->put(self::SETUP_ONLY, ! $staff->hasTwoFactor() && ! TestTwoFactorCode::active());
        $request->session()->put(EnsureHqStaff::LAST_SEEN, now()->getTimestamp());
        $staff->forceFill(['last_sign_in_at' => now()])->save();
        $this->audit->record('hq.sign_in.succeeded', 'hq_staff', $staff->id, staff: $staff);

        return $staff;
    }

    /** @return array{secret: string, otpauth_url: string, qr_svg: string} */
    public function beginTwoFactor(HqStaff $staff): array
    {
        if ($staff->hasTwoFactor()) {
            throw new ProblemException(409, 'two-factor-on', 'Two-step sign-in is already on', 'Ask an HQ owner to reset it if you lost your device.');
        }
        $secret = $this->google2fa->generateSecretKey(32);
        $staff->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => null])->save();

        $url = $this->google2fa->getQRCodeUrl('Unified Work Hub HQ', $staff->email, $secret);
        // Drawn here, so the secret never goes to an outside QR service.
        $qr = (new Writer(new ImageRenderer(new RendererStyle(200, 1), new SvgImageBackEnd)))->writeString($url);

        return ['secret' => $secret, 'otpauth_url' => $url, 'qr_svg' => $qr];
    }

    public function confirmTwoFactor(Request $request, HqStaff $staff, string $code): void
    {
        if ($staff->two_factor_secret === null || ! $this->verify($staff, $code)) {
            throw new ProblemException(422, 'two-factor-code-wrong', 'That code didn’t work', 'Check your authenticator app and enter the newest code.');
        }
        $staff->forceFill(['two_factor_confirmed_at' => now()])->save();
        $request->session()->put(self::SETUP_ONLY, false);
        $request->session()->regenerate();
        $this->audit->record('hq.two_factor.enabled', 'hq_staff', $staff->id, staff: $staff);
    }

    private function verify(HqStaff $staff, string $code): bool
    {
        if ($staff->two_factor_secret === null || preg_match('/^\d{6}$/', $code) !== 1) {
            return false;
        }
        if (TestTwoFactorCode::matches($code)) {
            return true; // test servers only
        }
        // Each code works once: the step it was issued in must be newer than the last one used.
        $step = $this->google2fa->verifyKeyNewer($staff->two_factor_secret, $code, $staff->two_factor_last_step ?? 0, 1);
        if (! is_int($step)) {
            return false;
        }
        $staff->forceFill(['two_factor_last_step' => $step])->save();

        return true;
    }

    private static function dummyHash(): string
    {
        static $hash = null;

        return $hash ??= Hash::make('uwh-hq-timing-equaliser');
    }
}
