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
    public function __construct(private People $people, private Covers $covers) {}

    /**
     * The approvers, with anyone away today replaced by their cover (ADR-0171): approver id =>
     * the away person they stand in for (null when they're asked for themselves).
     *
     * @param  list<array<string, string>>  $spec
     * @return array<string, string|null>
     */
    public function resolveWithCover(array $spec, string $companyId, ?string $except = null): array
    {
        $out = [];
        foreach ($this->resolve($spec, $companyId, $except) as $id) {
            $cover = $id === $except ? null : $this->covers->coverOf($id, $companyId, $except);
            if ($cover === null) {
                $out[$id] = null;

                continue;
            }
            // Someone asked in their own right keeps that; otherwise they stand in for the first away person.
            if (! array_key_exists($cover, $out)) {
                $out[$cover] = $id;
            }
        }

        return $out;
    }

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
