<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Models\GroupPolicy;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\User;
use App\Support\Security\TestTwoFactorCode;
use Illuminate\Support\Carbon;

/**
 * Compulsory two-step sign-in with a grace period (Sprint 3 competitor review):
 * when a group turns it on, everyone gets `two_factor_grace_days` to set it up,
 * counted from when it was turned on or from when they joined, whichever is
 * later. After that they can only reach the set-up screens.
 *
 * Sprint 54A (ADR-0150): people who hold the keys (owners, admins, finance,
 * HR) must use two-step whatever the group chose, with 7 days to set it up.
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

    /** Roles that can see money or people's records, or change who can do what. */
    public const PRIVILEGED = ['group_owner', 'group_admin', 'group_finance', 'company_owner', 'company_admin', 'finance', 'hr'];

    public const PRIVILEGED_GRACE_DAYS = 7;

    /** When this person must have two-step set up by, or null when they needn't. */
    public function dueAt(User $user): ?Carbon
    {
        // On a test server with the fixed code (UWH_TEST_TWO_FACTOR_CODE) nobody has to set it up,
        // so there's no deadline and no banner saying otherwise (owner's decision, 1 Jan 2027).
        if ($user->hasTwoFactor() || TestTwoFactorCode::active()) {
            return null;
        }
        $policy = $this->policy();
        $privileged = $this->privilegedDue($user);
        if ($policy === null || ! $policy->require_two_factor) {
            return $privileged;
        }
        $group = $this->groupDue($policy, $user);

        return $privileged !== null && $privileged->lessThan($group) ? $privileged : $group;
    }

    /** Owners, admins, finance and HR: 7 days from joining or from when this rule began, whichever is later. */
    private function privilegedDue(User $user): ?Carbon
    {
        $joined = Membership::query()->where('user_id', $user->id)->whereIn('role', self::PRIVILEGED)->min('created_at');
        if (! is_string($joined)) {
            return null;
        }
        $from = Carbon::parse((string) config('uwh.identity.privileged_two_factor_from', '2026-12-27'));
        $since = Carbon::parse($joined)->greaterThan($from) ? Carbon::parse($joined) : $from;

        return $since->copy()->addDays(self::PRIVILEGED_GRACE_DAYS);
    }

    private function groupDue(GroupPolicy $policy, User $user): Carbon
    {
        $since = $policy->two_factor_required_at ?? now();
        $joined = Membership::query()->where('user_id', $user->id)->min('created_at');
        if (is_string($joined) && Carbon::parse($joined)->greaterThan($since)) {
            $since = Carbon::parse($joined);
        }

        return $since->copy()->addDays($policy->two_factor_grace_days);
    }

    public function setupRequiredNow(User $user): bool
    {
        if (TestTwoFactorCode::active()) {
            return false; // test servers only (UWH_TEST_TWO_FACTOR_CODE)
        }
        $due = $this->dueAt($user);

        return $due !== null && ! $due->isFuture();
    }
}
