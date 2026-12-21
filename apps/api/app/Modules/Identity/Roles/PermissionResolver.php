<?php

declare(strict_types=1);

namespace App\Modules\Identity\Roles;

use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\Role;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Modules\ModuleRegistry;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;

/**
 * Turns a person's memberships into EffectivePermissions (ADR-0020).
 * Registered as a scoped binding: worked out once per request or job, and
 * forgotten when roles change.
 */
final class PermissionResolver
{
    /** @var array<string, EffectivePermissions> */
    private array $cache = [];

    public function __construct(
        private readonly TenantContextManager $tenancy,
        private readonly Organisations $organisations,
        private readonly RoleCatalogue $catalogue,
        private readonly ModuleRegistry $modules,
    ) {}

    public function for(string $userId): EffectivePermissions
    {
        $current = $this->tenancy->current();
        if ($current === null) {
            return EffectivePermissions::none();
        }

        return $this->cache[$current->groupId.':'.$userId] ??= $this->resolve($current, $userId);
    }

    public function forget(?string $userId = null): void
    {
        if ($userId === null) {
            $this->cache = [];

            return;
        }
        foreach (array_keys($this->cache) as $key) {
            if (str_ends_with($key, ':'.$userId)) {
                unset($this->cache[$key]);
            }
        }
    }

    /**
     * Permissions a membership's role carries, limited to what its level allows.
     *
     * @return array{level: string, permissions: list<string>, owner: bool}
     */
    public function roleGrants(string $roleKey, ?Role $custom): array
    {
        if ($roleKey === Membership::ROLE_CUSTOM && $custom !== null) {
            $base = $this->catalogue->get($custom->base);
            $level = $base->level ?? SystemRole::LEVEL_COMPANY;
            $ceiling = $this->catalogue->ceiling($level);

            return ['level' => $level, 'permissions' => array_values(array_intersect($custom->permissions, $ceiling)), 'owner' => false];
        }

        $system = $this->catalogue->get($roleKey);
        if ($system === null) {
            return ['level' => SystemRole::LEVEL_COMPANY, 'permissions' => [], 'owner' => false];
        }

        return ['level' => $system->level, 'permissions' => $system->permissions, 'owner' => $roleKey === RoleCatalogue::OWNER];
    }

    private function resolve(TenantContext $current, string $userId): EffectivePermissions
    {
        // Custom roles can be company-specific; read with the whole group visible.
        $memberships = $this->tenancy->run(
            new TenantContext($current->groupId, $this->organisations->companyIds(), $current->userId),
            fn () => Membership::query()->active()->where('user_id', $userId)->with('customRole')->get(),
        );

        $scopes = array_map(static fn (array $d): string => $d['scope'], $this->modules->permissionDetails());
        $owner = false;
        $groupLevel = false;
        $groupScoped = [];
        $everywhere = [];
        $companies = [];
        $guests = [];

        foreach ($memberships as $membership) {
            $grants = $this->roleGrants($membership->role, $membership->customRole);
            if ($membership->company_id === null) {
                $groupLevel = true;
                $owner = $owner || $grants['owner'];
                foreach ($grants['permissions'] as $permission) {
                    ($scopes[$permission] ?? null) === 'group' ? $groupScoped[] = $permission : $everywhere[] = $permission;
                }

                continue;
            }

            $companies[$membership->company_id] = array_values(array_filter(
                $grants['permissions'],
                static fn (string $p): bool => ($scopes[$p] ?? null) === 'company',
            ));
            if ($grants['level'] === SystemRole::LEVEL_GUEST) {
                $guests[] = $membership->company_id;
            }
        }

        return new EffectivePermissions(
            owner: $owner,
            groupLevel: $groupLevel,
            groupScoped: array_values(array_unique($groupScoped)),
            everywhere: array_values(array_unique($everywhere)),
            companies: $companies,
            guestCompanyIds: $groupLevel ? [] : $guests,
            scopes: $scopes,
        );
    }
}
