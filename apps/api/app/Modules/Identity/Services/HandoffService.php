<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Models\SignInHandoff;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Facades\DB;

/** Single-use, 2-minute codes that carry a fresh sign-up to its new web address. */
final class HandoffService
{
    /** @param bool $twoFactorPassed The source session already passed two-step sign-in (company switch). */
    public function create(User $user, string $groupId, bool $twoFactorPassed = false): string
    {
        $code = SecretToken::generate();

        SignInHandoff::create([
            'user_id' => $user->id,
            'group_id' => $groupId,
            'token_hash' => SecretToken::hash($code),
            'expires_at' => now()->addSeconds((int) config('uwh.identity.handoff_seconds', 120)),
            'two_factor_passed' => $twoFactorPassed,
        ]);

        return $code;
    }

    /** @return array{user: User, two_factor_passed: bool}|null */
    public function redeem(string $code, string $groupId): ?array
    {
        return DB::transaction(function () use ($code, $groupId): ?array {
            $handoff = SignInHandoff::query()->where('token_hash', SecretToken::hash($code))->lockForUpdate()->first();

            if ($handoff === null || $handoff->used_at !== null || $handoff->expires_at->isPast() || $handoff->group_id !== $groupId) {
                return null;
            }

            $handoff->forceFill(['used_at' => now()])->save();
            $user = User::query()->find($handoff->user_id);

            return $user instanceof User ? ['user' => $user, 'two_factor_passed' => $handoff->two_factor_passed] : null;
        });
    }
}
