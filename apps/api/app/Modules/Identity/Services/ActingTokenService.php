<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Contracts\ActingTokens;
use App\Modules\Identity\Models\User;
use Laravel\Sanctum\PersonalAccessToken;

/** Short-lived tokens for the assistant to act as someone (Sprint 47B-3, ADR-0138). */
final readonly class ActingTokenService implements ActingTokens
{
    public function issue(string $userId, string $groupId, int $minutes = 5): ?string
    {
        $user = User::query()->find($userId);
        if (! $user instanceof User) {
            return null;
        }

        return $user->createToken('My Buddy on WhatsApp', [MobileTokenService::groupAbility($groupId)], now()->addMinutes(max(1, min(15, $minutes))))->plainTextToken;
    }

    public function revoke(string $plainToken): void
    {
        PersonalAccessToken::findToken($plainToken)?->delete();
    }
}
