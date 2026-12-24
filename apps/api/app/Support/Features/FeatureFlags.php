<?php

declare(strict_types=1);

namespace App\Support\Features;

use Laravel\Pennant\Feature;

/**
 * Feature flags for user-facing changes (CLAUDE.md), scoped per group so a
 * feature can be switched on for one customer at a time. Backed by Laravel
 * Pennant; every flag is off unless switched on.
 */
final class FeatureFlags
{
    /** Passkey sign-in (groundwork in Sprint 3, finished in Sprint 20D). */
    public const PASSKEYS = 'passkeys';

    /** Sign in with Google or Microsoft (Sprint 20D, ADR-0039). */
    public const SOCIAL_SIGN_IN = 'social-sign-in';

    /** WhatsApp paid from Unified Work Hub credit instead of a card on Meta (Sprint 29D, ADR-0077). */
    public const WHATSAPP_CREDITS = 'whatsapp-credits';

    public const ALL = [self::PASSKEYS, self::SOCIAL_SIGN_IN, self::WHATSAPP_CREDITS];

    /** Plain-language descriptions, shown in the HQ console (ADR-0021). */
    public const DESCRIPTIONS = [
        self::PASSKEYS => 'Sign in with a passkey (fingerprint, face or device PIN).',
        self::SOCIAL_SIGN_IN => 'Sign in with a Google or Microsoft account.',
        self::WHATSAPP_CREDITS => 'WhatsApp messages paid from credit bought here, instead of a card on Meta.',
    ];

    public static function define(): void
    {
        foreach (self::ALL as $flag) {
            Feature::define($flag, static fn (): bool => false);
        }
    }

    public static function describe(string $flag): string
    {
        return self::DESCRIPTIONS[$flag] ?? $flag;
    }

    public static function activeForGroup(string $flag, string $groupId): bool
    {
        return Feature::for(self::scope($groupId))->active($flag);
    }

    public static function activateForGroup(string $flag, string $groupId): void
    {
        Feature::for(self::scope($groupId))->activate($flag);
    }

    public static function deactivateForGroup(string $flag, string $groupId): void
    {
        Feature::for(self::scope($groupId))->deactivate($flag);
    }

    /** Back to the default (off) by removing the group's stored value. */
    public static function resetForGroup(string $flag, string $groupId): void
    {
        Feature::for(self::scope($groupId))->forget($flag);
    }

    /**
     * Every flag's value for a group.
     *
     * @return array<string, bool>
     */
    public static function forGroup(string $groupId): array
    {
        $values = [];
        foreach (self::ALL as $flag) {
            $values[$flag] = self::activeForGroup($flag, $groupId);
        }

        return $values;
    }

    private static function scope(string $groupId): string
    {
        return 'group:'.$groupId;
    }
}
