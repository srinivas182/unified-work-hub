<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Models\AccessGrant;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Roles\PermissionResolver;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;

/**
 * Works out which companies a person can see in the current group: all of
 * them with a group-level role, otherwise those with an active membership.
 * In companies where they are a guest, only records shared with them
 * (access grants) are visible (ADR-0020).
 */
final readonly class MembershipContext
{
    public function __construct(
        private TenantContextManager $tenancy,
        private Organisations $organisations,
        private PermissionResolver $permissions,
    ) {}

    public function isMember(string $userId): bool
    {
        return Membership::query()->active()->where('user_id', $userId)->exists();
    }

    public function isPending(string $userId): bool
    {
        return Membership::query()->where('user_id', $userId)->where('status', Membership::STATUS_PENDING)->exists();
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

        $effective = $this->permissions->for($userId);
        if (! $effective->groupLevel && $effective->companies === []) {
            return false;
        }

        $active = $this->organisations->companyIds();
        $companyIds = $effective->groupLevel
            ? $active
            : array_values(array_intersect($active, array_keys($effective->companies)));
        if ($companyIds === [] && ! $effective->groupLevel) {
            return false;
        }
        $guestCompanyIds = array_values(array_intersect($effective->guestCompanyIds, $companyIds));

        $grantIds = [];
        if ($guestCompanyIds !== []) {
            $grantIds = $this->tenancy->run(
                new TenantContext($groupId, $companyIds, $userId),
                static fn (): array => array_values(array_unique(array_map(strval(...),
                    AccessGrant::query()->active()->where('user_id', $userId)->pluck('resource_id')->all()))),
            );
        }

        $this->tenancy->set(new TenantContext($groupId, $companyIds, $userId, $guestCompanyIds, $grantIds));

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
}
