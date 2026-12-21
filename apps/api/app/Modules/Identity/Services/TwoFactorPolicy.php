<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Models\GroupPolicy;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Carbon;

/**
 * Compulsory two-step sign-in with a grace period (Sprint 3 competitor review):
 * when a group turns it on, everyone gets `two_factor_grace_days` to set it up,
 * counted from when it was turned on or from when they joined, whichever is
 * later. After that they can only reach the set-up screens.
 */
final class TwoFactorPolicy
{
    private ?GroupPolicy $policy = null;

    private bool $loaded = false;

    public function policy(): ?GroupPolicy
    {
        if (! $this->loaded) {
            $this->policy = GroupPolicy::query()->first();
            $this->loaded = true;
        }

        return $this->policy;
    }

    public function forget(): void
    {
        $this->loaded = false;
        $this->policy = null;
    }

    /** When this person must have two-step set up by, or null when they needn't. */
    public function dueAt(User $user): ?Carbon
    {
        $policy = $this->policy();
        if ($policy === null || ! $policy->require_two_factor || $user->hasTwoFactor()) {
            return null;
        }

        $since = $policy->two_factor_required_at ?? now();
        $joined = Membership::query()->where('user_id', $user->id)->min('created_at');
        if (is_string($joined) && Carbon::parse($joined)->greaterThan($since)) {
            $since = Carbon::parse($joined);
        }

        return $since->copy()->addDays($policy->two_factor_grace_days);
    }

    public function setupRequiredNow(User $user): bool
    {
        $due = $this->dueAt($user);

        return $due !== null && ! $due->isFuture();
    }
}
