<?php

declare(strict_types=1);

namespace App\Modules\Identity\Roles;

/**
 * Everything one person may do in the current group, worked out once per
 * request by PermissionResolver (ADR-0020).
 *
 * Group-scoped permissions come only from a group-level role. Company-scoped
 * permissions from a group-level role apply in every company; those from a
 * company role apply in that company only.
 */
final readonly class EffectivePermissions
{
    /**
     * @param  list<string>  $groupScoped  Group-wide permissions (from the group-level role).
     * @param  list<string>  $everywhere  Company permissions that apply in every company (from the group-level role).
     * @param  array<string, list<string>>  $companies  Company permissions per company id (from company roles).
     * @param  list<string>  $guestCompanyIds  Companies where the person is only a guest.
     * @param  array<string, string>  $scopes  Scope of every known permission ('group' or 'company').
     */
    public function __construct(
        public bool $owner,
        public bool $groupLevel,
        public array $groupScoped,
        public array $everywhere,
        public array $companies,
        public array $guestCompanyIds,
        private array $scopes,
    ) {}

    public static function none(): self
    {
        return new self(false, false, [], [], [], [], []);
    }

    /**
     * May the person do this? For a company permission with no company given,
     * the answer is "yes in at least one company" (used for menus and lists).
     */
    public function allows(string $permission, ?string $companyId = null): bool
    {
        $scope = $this->scopes[$permission] ?? null;
        if ($scope === null) {
            return false;
        }
        if ($this->owner) {
            return true;
        }
        if ($scope === 'group') {
            return in_array($permission, $this->groupScoped, true);
        }
        if (in_array($permission, $this->everywhere, true)) {
            return true;
        }
        if ($companyId !== null) {
            return in_array($permission, $this->companies[$companyId] ?? [], true);
        }
        foreach ($this->companies as $permissions) {
            if (in_array($permission, $permissions, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * What the person may do in one company (group-wide permissions included
     * when they hold a group-level role).
     *
     * @return list<string>
     */
    public function inCompany(string $companyId): array
    {
        if ($this->owner) {
            return array_keys($this->scopes);
        }
        $all = array_values(array_unique([...$this->groupScoped, ...$this->everywhere, ...($this->companies[$companyId] ?? [])]));
        sort($all);

        return $all;
    }

    /**
     * Prevents people handing out more than they have: every permission must
     * be one the person holds in that company (or group-wide, for group roles).
     *
     * @param  list<string>  $permissions
     */
    public function covers(array $permissions, ?string $companyId): bool
    {
        if ($this->owner) {
            return true;
        }
        foreach ($permissions as $permission) {
            // "x-own" is a narrower form of "x": holding "x" covers giving "x-own".
            $candidates = str_ends_with($permission, '-own') ? [$permission, substr($permission, 0, -4)] : [$permission];
            $ok = false;
            foreach ($candidates as $candidate) {
                $ok = $ok || ($companyId === null
                    ? (in_array($candidate, $this->groupScoped, true) || in_array($candidate, $this->everywhere, true))
                    : $this->allows($candidate, $companyId));
            }
            if (! $ok) {
                return false;
            }
        }

        return true;
    }

    public function isGuestIn(string $companyId): bool
    {
        return in_array($companyId, $this->guestCompanyIds, true);
    }
}
