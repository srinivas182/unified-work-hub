<?php

declare(strict_types=1);

namespace App\Modules\Targets\Services;

use App\Modules\Identity\Contracts\People;

/**
 * Turns "the owner", "supervisors" or a named person into user ids. Roles
 * starting with "group_" are looked up group-wide; others in the company.
 */
final readonly class Recipients
{
    public function __construct(private People $people) {}

    /**
     * @param  list<array<string, string>>  $to
     * @return list<string>
     */
    public function resolve(array $to, string $companyId, ?string $ownerId): array
    {
        $ids = [];
        foreach ($to as $who) {
            $ids = [...$ids, ...match ($who['kind'] ?? '') {
                'owner' => $ownerId !== null ? [$ownerId] : [],
                'role' => $this->people->withRole((string) ($who['role'] ?? ''), str_starts_with((string) ($who['role'] ?? ''), 'group_') ? null : $companyId),
                'user' => [(string) ($who['id'] ?? '')],
                default => [],
            }];
        }

        return array_values(array_unique(array_filter($ids)));
    }
}
