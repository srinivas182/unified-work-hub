<?php

declare(strict_types=1);

namespace App\Modules\Identity\Roles;

use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\Role;
use App\Support\Http\ProblemException;

/**
 * Checks that a person may give a role (by invitation, invite link or role
 * change). Nobody can give more than they hold, only owners create owners,
 * and group-wide roles need a group-level giver (ADR-0020).
 */
final readonly class RoleAssignment
{
    public function __construct(
        private RoleCatalogue $catalogue,
        private PermissionResolver $resolver,
    ) {}

    /**
     * @param  string|null  $companyId  Where the role is given; null for a group-wide membership.
     */
    public function check(EffectivePermissions $actor, string $roleKey, ?string $roleId, ?string $companyId, bool $baselineStaff = false): AssignableRole
    {
        $custom = null;
        if ($roleKey === Membership::ROLE_CUSTOM) {
            $custom = $roleId !== null ? Role::query()->find($roleId) : null;
            if ($custom === null || ($custom->company_id !== null && $custom->company_id !== $companyId)) {
                throw self::invalid('Choose a role that exists for this company.');
            }
        } elseif (! $this->catalogue->has($roleKey)) {
            throw self::invalid('Choose one of the roles in the list.');
        }

        if ($roleKey === RoleCatalogue::OWNER && ! $actor->owner) {
            throw self::forbidden('Only a group owner can make someone a group owner.');
        }

        $grants = $this->resolver->roleGrants($roleKey, $custom);
        $groupLevel = $grants['level'] === SystemRole::LEVEL_GROUP;

        if (! $groupLevel && $companyId === null) {
            throw self::invalid('Choose a group-wide role.');
        }
        if ($groupLevel && ! $actor->groupLevel) {
            throw self::forbidden('Only group owners and admins can give group-wide roles.');
        }
        // People who keep staff records may invite new starters with the baseline staff role (ADR-0061), even without all its access.
        $baseline = $baselineStaff && $roleKey === 'staff' && $custom === null;
        if (! $baseline && ! $actor->covers($grants['permissions'], $groupLevel ? null : $companyId)) {
            throw self::forbidden('You can only give roles with access you have yourself.');
        }

        return new AssignableRole($roleKey, $custom?->id, $grants['level'], $grants['permissions']);
    }

    private static function invalid(string $message): ProblemException
    {
        return new ProblemException(422, 'validation', 'Some details need fixing', $message, ['errors' => ['role' => [$message]]]);
    }

    private static function forbidden(string $message): ProblemException
    {
        return new ProblemException(403, 'forbidden', 'Not allowed', $message);
    }
}
