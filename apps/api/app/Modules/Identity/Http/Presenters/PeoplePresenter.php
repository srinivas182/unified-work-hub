<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Presenters;

use App\Modules\Identity\Contracts\Access;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Permissions;
use App\Modules\Identity\Roles\RoleCatalogue;
use App\Modules\Identity\Roles\SystemRole;

/**
 * API shapes for people and roles. Hidden fields (ADR-0020): contact details
 * are left out unless the viewer may see them, and `hidden_fields` says which
 * were left out so screens can show "Hidden" instead of a blank.
 */
final readonly class PeoplePresenter
{
    public function __construct(private Access $access, private RoleCatalogue $catalogue) {}

    /** @return array<string, mixed> */
    public function person(Membership $membership): array
    {
        $user = $membership->user;
        $canSeeContact = $membership->company_id === null
            ? $this->access->allowsGroupWide(Permissions::PERSON_VIEW_CONTACT)
            : in_array($membership->company_id, $this->access->companiesWhere(Permissions::PERSON_VIEW_CONTACT), true);

        return [
            'id' => $membership->id,
            'user_id' => $membership->user_id,
            'name' => $user?->name,
            'email' => $canSeeContact ? $user?->email : null,
            'phone' => $canSeeContact ? $user?->phone : null,
            'hidden_fields' => $canSeeContact ? [] : ['email', 'phone'],
            'company_id' => $membership->company_id,
            'role' => $membership->role,
            'role_id' => $membership->role_id,
            'role_name' => $this->roleName($membership->role, $membership->customRole),
            'status' => $membership->status,
            'two_factor_enabled' => $user?->hasTwoFactor() ?? false,
            'joined_at' => $membership->created_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public function systemRole(SystemRole $role): array
    {
        return [
            'key' => $role->key,
            'name' => $role->name,
            'description' => $role->description,
            'level' => $role->level,
            'permissions' => $role->permissions,
            'editable' => false,
        ];
    }

    /** @return array<string, mixed> */
    public function customRole(Role $role, int $members = 0): array
    {
        return [
            'id' => $role->id,
            'key' => Membership::ROLE_CUSTOM,
            'name' => $role->name,
            'description' => $role->description,
            'base' => $role->base,
            'level' => $this->catalogue->get($role->base)->level ?? SystemRole::LEVEL_COMPANY,
            'company_id' => $role->company_id,
            'permissions' => $role->permissions,
            'member_count' => $members,
            'editable' => true,
        ];
    }

    public function roleName(string $key, ?Role $custom): string
    {
        if ($key === Membership::ROLE_CUSTOM) {
            return $custom->name ?? 'Custom role';
        }

        return $this->catalogue->get($key)->name ?? $key;
    }
}
