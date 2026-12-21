<?php

declare(strict_types=1);

namespace App\Modules\Identity\Roles;

use App\Support\Modules\ModuleRegistry;
use JsonException;
use RuntimeException;

/**
 * The system roles, read from `system-roles.json`, with permissions collected
 * from module manifests. Group owners always get every permission.
 */
final class RoleCatalogue
{
    public const OWNER = 'group_owner';

    /** @var array<string, SystemRole>|null */
    private ?array $roles = null;

    public function __construct(private readonly ModuleRegistry $modules) {}

    /** @return array<string, SystemRole> */
    public function all(): array
    {
        return $this->roles ??= $this->load();
    }

    public function get(string $key): ?SystemRole
    {
        return $this->all()[$key] ?? null;
    }

    public function has(string $key): bool
    {
        return isset($this->all()[$key]);
    }

    /** @return list<string> */
    public function keys(): array
    {
        return array_keys($this->all());
    }

    /**
     * The most a custom role built on this level may contain.
     *
     * - Group level: anything.
     * - Company level: company-scoped permissions only.
     * - Guest: only what some built-in guest role has (modules decide what is safe for outsiders).
     *
     * @return list<string>
     */
    public function ceiling(string $level): array
    {
        $details = $this->modules->permissionDetails();
        if ($level === SystemRole::LEVEL_GROUP) {
            return array_keys($details);
        }
        if ($level === SystemRole::LEVEL_COMPANY) {
            return array_keys(array_filter($details, static fn (array $d): bool => $d['scope'] === 'company'));
        }

        $guest = [];
        foreach ($this->all() as $role) {
            if ($role->isGuest()) {
                array_push($guest, ...$role->permissions);
            }
        }
        $guest = array_values(array_unique($guest));
        sort($guest);

        return $guest;
    }

    /** @return array<string, SystemRole> */
    private function load(): array
    {
        try {
            $data = json_decode((string) file_get_contents(__DIR__.'/system-roles.json'), true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new RuntimeException('system-roles.json is not valid JSON.', 0, $e);
        }
        if (! is_array($data) || ! is_array($data['roles'] ?? null)) {
            throw new RuntimeException('system-roles.json must contain "roles".');
        }

        $all = array_keys($this->modules->permissionDetails());
        $roles = [];
        foreach ($data['roles'] as $row) {
            if (! is_array($row) || ! is_string($row['key'] ?? null) || ! in_array($row['level'] ?? null, ['group', 'company', 'guest'], true)) {
                throw new RuntimeException('Each system role needs a key and a level.');
            }
            /** @var 'group'|'company'|'guest' $level */
            $level = $row['level'];
            $permissions = $row['key'] === self::OWNER ? $all : $this->modules->roleDefaults($row['key']);
            if ($level !== SystemRole::LEVEL_GROUP) {
                // A company or guest role can never carry group-wide powers.
                $details = $this->modules->permissionDetails();
                $permissions = array_values(array_filter($permissions, static fn (string $p): bool => $details[$p]['scope'] === 'company'));
            }
            $roles[$row['key']] = new SystemRole(
                key: $row['key'],
                level: $level,
                name: is_string($row['name'] ?? null) ? $row['name'] : $row['key'],
                description: is_string($row['description'] ?? null) ? $row['description'] : '',
                permissions: $permissions,
            );
        }

        return $roles;
    }
}
