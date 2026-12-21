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
    /** Passkey sign-in (Sprint 3 groundwork; finished in a later sprint). */
    public const PASSKEYS = 'passkeys';

    public const ALL = [self::PASSKEYS];

    public static function define(): void
    {
        foreach (self::ALL as $flag) {
            Feature::define($flag, static fn (): bool => false);
        }
    }

    public static function activeForGroup(string $flag, string $groupId): bool
    {
        return Feature::for(self::scope($groupId))->active($flag);
    }

    public static function activateForGroup(string $flag, string $groupId): void
    {
        Feature::for(self::scope($groupId))->activate($flag);
    }

    private static function scope(string $groupId): string
    {
        return 'group:'.$groupId;
    }
}
