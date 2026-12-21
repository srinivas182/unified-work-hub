<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Models\Membership;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;

/**
 * Works out which companies a person can see in the current group: all of
 * them with a group-level role, otherwise those with an active membership.
 */
final readonly class MembershipContext
{
    public function __construct(
        private TenantContextManager $tenancy,
        private Organisations $organisations,
    ) {}

    public function isMember(string $userId): bool
    {
        return Membership::query()->active()->where('user_id', $userId)->exists();
    }

    /**
     * Narrows the current group context to what this person may see.
     * Returns false when they have no active membership in the group.
     */
    public function applyFor(string $userId): bool
    {
        $groupId = $this->tenancy->current()?->groupId;
        if ($groupId === null) {
            return false;
        }

        $memberships = Membership::query()->active()->where('user_id', $userId)->get();
        if ($memberships->isEmpty()) {
            return false;
        }

        $companyIds = $memberships->contains(fn (Membership $m): bool => $m->isGroupLevel())
            ? $this->organisations->companyIds()
            : array_values(array_map(strval(...), $memberships->pluck('company_id')->filter()->unique()->sort()->all()));

        $this->tenancy->set(new TenantContext($groupId, $companyIds, $userId));

        return true;
    }

    /**
     * Runs work with every company of the current group visible, for lookups
     * that happen before a person is known (e.g. opening an invitation link,
     * which is itself the secret).
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function withWholeGroup(callable $callback): mixed
    {
        $current = $this->tenancy->current() ?? throw new \LogicException('No tenant context.');

        return $this->tenancy->run(
            new TenantContext($current->groupId, $this->organisations->companyIds(), $current->userId),
            $callback(...),
        );
    }

    public function roleIn(string $userId, ?string $companyId = null): ?string
    {
        $memberships = Membership::query()->active()->where('user_id', $userId)->get();
        $groupLevel = $memberships->first(fn (Membership $m): bool => $m->isGroupLevel());
        if ($groupLevel !== null) {
            return $groupLevel->role;
        }

        return $companyId === null ? null : $memberships->firstWhere('company_id', $companyId)?->role;
    }
}
