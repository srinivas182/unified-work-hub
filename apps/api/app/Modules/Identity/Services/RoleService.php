<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Roles\PermissionResolver;
use App\Modules\Identity\Roles\RoleCatalogue;
use App\Modules\Identity\Roles\SystemRole;
use App\Support\Http\ProblemException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Custom roles (ADR-0020): start from a built-in role and tick or untick
 * permissions. Guard rails:
 * - a custom role stays within its base level (company roles never get group
 *   powers; guest roles only what built-in guest roles may have);
 * - nobody creates a role with more access than they hold;
 * - group-wide roles need a group-level role; company admins create roles for
 *   their own company;
 * - a role in use can't be deleted (move its people first).
 */
final readonly class RoleService
{
    public function __construct(
        private RoleCatalogue $catalogue,
        private PermissionResolver $permissions,
        private AuditTrail $audit,
    ) {}

    /** @param list<string> $permissions */
    public function create(User $actor, string $name, ?string $description, string $base, array $permissions, ?string $companyId): Role
    {
        $clean = $this->validate($actor, $base, $permissions, $companyId);

        return $this->saving(function () use ($actor, $name, $description, $base, $clean, $companyId): Role {
            $role = Role::create([
                'company_id' => $companyId,
                'name' => $name,
                'description' => $description,
                'base' => $base,
                'permissions' => $clean,
                'created_by' => $actor->id,
            ]);
            $this->audit->record('identity.role.created', 'role', $role->id, $companyId, ['after' => self::snapshot($role)]);

            return $role;
        });
    }

    /** @param list<string> $permissions */
    public function update(User $actor, Role $role, string $name, ?string $description, array $permissions): Role
    {
        $this->assertMayManage($actor, $role->company_id);
        $clean = $this->validate($actor, $role->base, $permissions, $role->company_id);
        $before = self::snapshot($role);

        $role = $this->saving(function () use ($role, $name, $description, $clean, $before): Role {
            $role->fill(['name' => $name, 'description' => $description, 'permissions' => $clean])->save();
            $this->audit->record('identity.role.updated', 'role', $role->id, $role->company_id, ['before' => $before, 'after' => self::snapshot($role)]);

            return $role;
        });
        $this->permissions->forget();

        return $role;
    }

    public function delete(User $actor, Role $role): void
    {
        $this->assertMayManage($actor, $role->company_id);
        $inUse = Membership::query()->where('role_id', $role->id)->exists();
        if ($inUse) {
            throw new ProblemException(409, 'role-in-use', 'This role is still in use',
                'Give the people with this role another role first, then delete it.');
        }

        DB::transaction(function () use ($role): void {
            $this->audit->record('identity.role.deleted', 'role', $role->id, $role->company_id, ['before' => self::snapshot($role)]);
            $role->delete();
        });
    }

    /**
     * @param  list<string>  $permissions
     * @return list<string>
     */
    private function validate(User $actor, string $base, array $permissions, ?string $companyId): array
    {
        $this->assertMayManage($actor, $companyId);

        $baseRole = $this->catalogue->get($base);
        if ($baseRole === null || $base === RoleCatalogue::OWNER) {
            throw self::invalid('base', 'Choose a built-in role to start from.');
        }
        if ($companyId !== null && $baseRole->level === SystemRole::LEVEL_GROUP) {
            throw self::invalid('base', 'A role for one company can’t start from a group-wide role.');
        }

        $ceiling = $this->catalogue->ceiling($baseRole->level);
        $unknown = array_values(array_diff($permissions, $ceiling));
        if ($unknown !== []) {
            throw self::invalid('permissions', 'Some permissions can’t be given with this kind of role: '.implode(', ', $unknown).'.');
        }

        $effective = $this->permissions->for($actor->id);
        $clean = array_values(array_unique($permissions));
        sort($clean);
        // Group-wide roles are checked against group-wide access; company roles against that company.
        if (! $effective->covers($clean, $baseRole->level === SystemRole::LEVEL_GROUP ? null : $companyId)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can only create roles with access you have yourself.');
        }
        if ($companyId === null && $baseRole->level !== SystemRole::LEVEL_GROUP && ! $effective->groupLevel) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'Only group owners and admins can create roles for every company.');
        }

        return $clean;
    }

    private function assertMayManage(User $actor, ?string $companyId): void
    {
        $effective = $this->permissions->for($actor->id);
        $allowed = $companyId === null
            ? $effective->owner || in_array('identity.role.manage', $effective->everywhere, true)
            : $effective->allows('identity.role.manage', $companyId);

        if (! $allowed) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You don’t have permission to manage roles here.');
        }
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function saving(callable $callback): mixed
    {
        try {
            return DB::transaction($callback(...));
        } catch (QueryException $e) {
            if ($e->getCode() === '23505') {
                throw self::invalid('name', 'There’s already a role with this name.');
            }
            throw $e;
        }
    }

    /** @return array<string, mixed> */
    private static function snapshot(Role $role): array
    {
        return ['name' => $role->name, 'base' => $role->base, 'permissions' => $role->permissions, 'company_id' => $role->company_id];
    }

    private static function invalid(string $field, string $message): ProblemException
    {
        return new ProblemException(422, 'validation', 'Some details need fixing', $message, ['errors' => [$field => [$message]]]);
    }
}
