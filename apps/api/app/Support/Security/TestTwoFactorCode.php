<?php

declare(strict_types=1);

namespace App\Support\Security;

/**
 * A fixed two-step code for test servers only (UWH_TEST_TWO_FACTOR_CODE, for example 123456),
 * so testers don't need an authenticator app. It is accepted wherever an authenticator code is,
 * for HQ staff and workspace people. Production never accepts it, whatever the setting says.
 */
final class TestTwoFactorCode
{
    /** The fixed code, or null when it's off or this is production. */
    public static function code(): ?string
    {
        if (app()->environment('production')) {
            return null;
        }
        $code = (string) config('uwh.identity.test_two_factor_code', '');

        return preg_match('/^\d{6}$/', $code) === 1 ? $code : null;
    }

    /** On a test server with the fixed code set, two-step set-up isn't forced on anyone. */
    public static function active(): bool
    {
        return self::code() !== null;
    }

    public static function matches(string $code): bool
    {
        $fixed = self::code();

        return $fixed !== null && hash_equals($fixed, str_replace(' ', '', $code));
    }
}
