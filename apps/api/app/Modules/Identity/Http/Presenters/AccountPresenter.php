<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Presenters;

use App\Modules\Identity\Models\Invitation;
use App\Modules\Identity\Models\User;

/** API shapes for identity resources. Never exposes secrets or hashes. */
final class AccountPresenter
{
    /** @return array<string, mixed> */
    public static function user(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'email_verified' => $user->email_verified_at !== null,
            'two_factor_enabled' => $user->hasTwoFactor(),
            'locale' => $user->locale,
        ];
    }

    /** @return array<string, mixed> */
    public static function invitation(Invitation $invitation, bool $showContact): array
    {
        return [
            'id' => $invitation->id,
            'company_id' => $invitation->company_id,
            'email' => $showContact ? $invitation->email : null,
            'phone' => $showContact ? $invitation->phone : null,
            'hidden_fields' => $showContact ? [] : ['email', 'phone'],
            'role' => $invitation->role,
            'role_id' => $invitation->role_id,
            'status' => match (true) {
                $invitation->accepted_at !== null => 'accepted',
                $invitation->revoked_at !== null => 'cancelled',
                $invitation->expires_at->isPast() => 'expired',
                default => 'pending',
            },
            'expires_at' => $invitation->expires_at->toIso8601String(),
            'created_at' => $invitation->created_at?->toIso8601String(),
        ];
    }
}
