<?php

declare(strict_types=1);

namespace App\Modules\Approvals\Services;

use App\Modules\Identity\Contracts\People;

/**
 * Turns "company owner", "group owner" or a named person into people.
 * Roles starting with "group_" are group-wide; others are in the company.
 * Nobody approves their own request, unless they are the only person who can.
 */
final readonly class Approvers
{
    public function __construct(private People $people) {}

    /**
     * @param  list<array<string, string>>  $spec
     * @return list<string>
     */
    public function resolve(array $spec, string $companyId, ?string $except = null): array
    {
        $ids = [];
        foreach ($spec as $who) {
            $role = (string) ($who['role'] ?? '');
            $ids = [...$ids, ...match ($who['kind'] ?? '') {
                'role' => $this->people->withRole($role, str_starts_with($role, 'group_') ? null : $companyId),
                'user' => $this->people->names([(string) ($who['id'] ?? '')]) !== [] ? [(string) $who['id']] : [],
                default => [],
            }];
        }
        $ids = array_values(array_unique($ids));
        $others = array_values(array_diff($ids, [$except]));
        if ($others !== []) {
            return $others;
        }
        // Nobody else: the group's owners or admins, then the requester themselves.
        $fallback = array_values(array_diff(array_unique([...$this->people->withRole('group_owner', null), ...$this->people->withRole('group_admin', null)]), [$except]));

        return $fallback !== [] ? $fallback : ($except !== null ? [$except] : []);
    }
}
