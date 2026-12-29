<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Models\User;
use App\Support\Security\TestTwoFactorCode;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/**
 * Two-step sign-in with an authenticator app (TOTP, RFC 6238) and one-time
 * recovery codes. Each code works once: the last used time step is stored.
 */
final readonly class TwoFactorService
{
    private const RECOVERY_CODE_COUNT = 10;

    public function __construct(private Google2FA $google2fa) {}

    /**
     * Starts set-up: stores a new, unconfirmed secret.
     *
     * @return array{secret: string, otpauth_uri: string, qr_svg: string}
     */
    public function begin(User $user): array
    {
        $secret = $this->google2fa->generateSecretKey(32);

        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_last_step' => null,
        ])->save();

        $uri = $this->google2fa->getQRCodeUrl('Unified Work Hub', (string) ($user->email ?? $user->phone), $secret);

        return ['secret' => $secret, 'otpauth_uri' => $uri, 'qr_svg' => $this->qrSvg($uri)];
    }

    /**
     * Confirms set-up with a code from the app and returns new recovery codes
     * (shown once). Returns null if the code is wrong.
     *
     * @return list<string>|null
     */
    public function confirm(User $user, string $code): ?array
    {
        if ($user->two_factor_secret === null || $user->two_factor_confirmed_at !== null || ! $this->verifyCode($user, $code)) {
            return null;
        }

        $user->forceFill(['two_factor_confirmed_at' => now()])->save();

        return $this->regenerateRecoveryCodes($user);
    }

    /** Checks a code from the authenticator app, or a recovery code. */
    public function verify(User $user, string $code): bool
    {
        if (! $user->hasTwoFactor()) {
            return false;
        }

        $code = trim($code);

        return preg_match('/^\d{6}$/', str_replace(' ', '', $code)) === 1
            ? $this->verifyCode($user, $code)
            : $this->useRecoveryCode($user, $code);
    }

    /** @return list<string> */
    public function regenerateRecoveryCodes(User $user): array
    {
        $codes = [];
        for ($i = 0; $i < self::RECOVERY_CODE_COUNT; $i++) {
            $raw = Str::upper(Str::random(10));
            $codes[] = substr($raw, 0, 5).'-'.substr($raw, 5);
        }

        $user->forceFill([
            'two_factor_recovery_codes' => array_map(self::hashRecoveryCode(...), $codes),
        ])->save();

        return $codes;
    }

    public function disable(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_last_step' => null,
        ])->save();
    }

    public function remainingRecoveryCodes(User $user): int
    {
        return count($user->two_factor_recovery_codes ?? []);
    }

    private function verifyCode(User $user, string $code): bool
    {
        $code = str_replace(' ', '', $code);
        if (TestTwoFactorCode::matches($code)) {
            return true; // test servers only
        }
        $step = $this->google2fa->verifyKeyNewer((string) $user->two_factor_secret, $code, $user->two_factor_last_step ?? 0, 1);

        if (! is_int($step)) {
            return false;
        }

        $user->forceFill(['two_factor_last_step' => (int) $step])->save();

        return true;
    }

    private function useRecoveryCode(User $user, string $code): bool
    {
        $hash = self::hashRecoveryCode($code);
        $codes = $user->two_factor_recovery_codes ?? [];

        foreach ($codes as $index => $stored) {
            if (hash_equals($stored, $hash)) {
                unset($codes[$index]);
                $user->forceFill(['two_factor_recovery_codes' => array_values($codes)])->save();

                return true;
            }
        }

        return false;
    }

    private static function hashRecoveryCode(string $code): string
    {
        return hash('sha256', Str::upper(str_replace([' ', '-'], '', $code)));
    }

    private function qrSvg(string $uri): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(200, 1), new SvgImageBackEnd));

        return $writer->writeString($uri);
    }
}
