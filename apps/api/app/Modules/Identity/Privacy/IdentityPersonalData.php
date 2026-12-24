<?php

declare(strict_types=1);

namespace App\Modules\Identity\Privacy;

use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\Passkey;
use App\Modules\Identity\Models\SocialAccount;
use App\Modules\Identity\Models\User;
use App\Support\Privacy\PersonalDataSource;

/**
 * Who the person is to us: their account and their place in this workspace (Sprint 31D).
 *
 * Erasing the account itself is done by PrivacyRequests, which knows whether
 * the person still belongs to another workspace.
 */
final class IdentityPersonalData implements PersonalDataSource
{
    public function label(): string
    {
        return 'Your account';
    }

    public function export(string $userId): array
    {
        $user = User::query()->find($userId);
        if ($user === null) {
            return [];
        }

        return [
            'name' => $user->name,
            'email' => $user->email,
            'cell_number' => $user->phone,
            'language' => $user->locale,
            'joined' => $user->created_at?->toIso8601String(),
            'two_step_sign_in' => $user->two_factor_confirmed_at !== null,
            'passkeys' => Passkey::query()->where('user_id', $userId)->pluck('name')->all(),
            'signs_in_with' => SocialAccount::query()->where('user_id', $userId)->pluck('provider')->all(),
            'roles_here' => Membership::query()->where('user_id', $userId)->get(['role', 'status', 'company_id', 'created_at'])
                ->map(static fn (Membership $m): array => ['role' => $m->role, 'status' => $m->status, 'company' => $m->company_id, 'since' => $m->created_at?->toIso8601String()])
                ->values()->all(),
        ];
    }

    public function erase(string $userId): array
    {
        return [];
    }
}
