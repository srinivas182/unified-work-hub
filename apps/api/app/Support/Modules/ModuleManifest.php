<?php

declare(strict_types=1);

namespace App\Support\Modules;

use InvalidArgumentException;

/**
 * A module's declaration, read from `app/Modules/{Module}/module.json` (ADR-0003).
 *
 * The manifest is the contract between a module and the platform: what it is,
 * what it registers, which permissions it defines, and which domain events it
 * publishes and consumes. HQ uses the same data to enable modules per package.
 */
final readonly class ModuleManifest
{
    /**
     * @param  list<string>  $providers  Fully qualified service provider classes.
     * @param  list<string>  $permissions  Permission strings in `module.resource.action` form.
     * @param  list<string>  $publishes  Domain event class names this module emits.
     * @param  list<string>  $consumes  Domain event class names this module listens to.
     * @param  list<string>  $roles  Deployment roles that load this module (`cell`, `control-plane`).
     * @param  array<string, array{label: string, scope: 'group'|'company', sensitive: bool}>  $permissionDetails  Plain-language label and scope per permission.
     * @param  array<string, list<string>>  $roleDefaults  Permissions this module gives each system role, keyed by role key (ADR-0020).
     * @param  array<string, string>  $auditEvents  Audit log actions this module records, with plain-language labels.
     * @param  list<array{key: string, label: string, route: string, permission: string|null}>  $actions  What a person (or the My Buddy assistant, Sprint 47B) can ask this module to do: one API route each, run with the person's own permissions.
     */
    public function __construct(
        public string $key,
        public string $name,
        public string $description,
        public string $version,
        public bool $core,
        public string $path,
        public array $providers = [],
        public array $permissions = [],
        public array $publishes = [],
        public array $consumes = [],
        public array $roles = [self::ROLE_CELL],
        public array $permissionDetails = [],
        public array $roleDefaults = [],
        public array $auditEvents = [],
        public array $actions = [],
    ) {}

    public const ROLE_CELL = 'cell';

    public const ROLE_CONTROL_PLANE = 'control-plane';

    public const ROLES = [self::ROLE_CELL, self::ROLE_CONTROL_PLANE];

    public function runsIn(string $role): bool
    {
        return in_array($role, $this->roles, true);
    }

    /**
     * Builds a manifest from decoded JSON, validating required fields.
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data, string $path): self
    {
        foreach (['key', 'name', 'version'] as $field) {
            if (! isset($data[$field]) || ! is_string($data[$field]) || $data[$field] === '') {
                throw new InvalidArgumentException("Module manifest at {$path} is missing \"{$field}\".");
            }
        }

        if (preg_match('/^[a-z][a-z0-9-]*$/', $data['key']) !== 1) {
            throw new InvalidArgumentException("Module key \"{$data['key']}\" must be lowercase kebab-case.");
        }

        $permissions = self::stringList($data, 'permissions', $path);
        foreach ($permissions as $permission) {
            if (preg_match('/^[a-z][a-z0-9-]*\.[a-z][a-z0-9_-]*\.[a-z][a-z0-9_-]*$/', $permission) !== 1) {
                throw new InvalidArgumentException("Permission \"{$permission}\" in {$path} must be module.resource.action.");
            }
            if (! str_starts_with($permission, $data['key'].'.')) {
                throw new InvalidArgumentException("Permission \"{$permission}\" must start with the module key \"{$data['key']}\".");
            }
        }

        $details = [];
        $rawDetails = $data['permission_details'] ?? [];
        if (! is_array($rawDetails)) {
            throw new InvalidArgumentException("\"permission_details\" in {$path} must be an object.");
        }
        foreach ($permissions as $permission) {
            $d = is_array($rawDetails[$permission] ?? null) ? $rawDetails[$permission] : [];
            $scope = ($d['scope'] ?? 'company') === 'group' ? 'group' : 'company';
            $details[$permission] = [
                'label' => is_string($d['label'] ?? null) ? $d['label'] : $permission,
                'scope' => $scope,
                'sensitive' => (bool) ($d['sensitive'] ?? false),
            ];
        }
        foreach (array_keys($rawDetails) as $key) {
            if (! in_array($key, $permissions, true)) {
                throw new InvalidArgumentException("permission_details in {$path} describes unknown permission \"{$key}\".");
            }
        }

        $roleDefaults = [];
        $rawDefaults = $data['role_defaults'] ?? [];
        if (! is_array($rawDefaults)) {
            throw new InvalidArgumentException("\"role_defaults\" in {$path} must be an object.");
        }
        foreach ($rawDefaults as $roleKey => $granted) {
            if (! is_string($roleKey) || ! is_array($granted)) {
                throw new InvalidArgumentException("\"role_defaults\" in {$path} must map role keys to lists.");
            }
            $list = [];
            foreach ($granted as $permission) {
                if ($permission === '*') {
                    array_push($list, ...$permissions);

                    continue;
                }
                if (! is_string($permission) || ! in_array($permission, $permissions, true)) {
                    throw new InvalidArgumentException("role_defaults.{$roleKey} in {$path} lists a permission the module does not declare.");
                }
                $list[] = $permission;
            }
            $roleDefaults[$roleKey] = array_values(array_unique($list));
        }

        $auditEvents = [];
        foreach ((is_array($data['audit_events'] ?? null) ? $data['audit_events'] : []) as $action => $label) {
            if (! is_string($action) || ! is_string($label) || ! str_starts_with($action, $data['key'].'.')) {
                throw new InvalidArgumentException("audit_events in {$path} must map \"{$data['key']}.…\" actions to labels.");
            }
            $auditEvents[$action] = $label;
        }

        $actions = [];
        foreach ((is_array($data['actions'] ?? null) ? $data['actions'] : []) as $action) {
            $permission = is_array($action) ? ($action['permission'] ?? null) : null;
            if (! is_array($action) || ! is_string($action['key'] ?? null) || ! str_starts_with($action['key'], $data['key'].'.')
                || ! is_string($action['label'] ?? null) || ! is_string($action['route'] ?? null)
                || ($permission !== null && (! is_string($permission) || ! in_array($permission, $permissions, true)))) {
                throw new InvalidArgumentException("actions in {$path} need a \"{$data['key']}.…\" key, a label, a route name and one of the module's permissions (or none).");
            }
            $actions[] = ['key' => $action['key'], 'label' => $action['label'], 'route' => $action['route'], 'permission' => $permission];
        }

        $roles = array_key_exists('roles', $data) ? self::stringList($data, 'roles', $path) : [self::ROLE_CELL];
        if ($roles === [] || array_diff($roles, self::ROLES) !== []) {
            throw new InvalidArgumentException('"roles" in '.$path.' must list one or more of: '.implode(', ', self::ROLES).'.');
        }

        return new self(
            key: $data['key'],
            name: $data['name'],
            description: is_string($data['description'] ?? null) ? $data['description'] : '',
            version: $data['version'],
            core: (bool) ($data['core'] ?? false),
            path: $path,
            providers: self::stringList($data, 'providers', $path),
            permissions: $permissions,
            publishes: self::stringList($data, 'publishes', $path),
            consumes: self::stringList($data, 'consumes', $path),
            roles: $roles,
            permissionDetails: $details,
            roleDefaults: $roleDefaults,
            auditEvents: $auditEvents,
            actions: $actions,
        );
    }

    /** Absolute path to the module's API routes file, if it has one. */
    public function routesFile(): ?string
    {
        $file = $this->path.'/routes/api.php';

        return is_file($file) ? $file : null;
    }

    /** Absolute path to the module's internal routes (cells, edge, control plane), if it has one. */
    public function internalRoutesFile(): ?string
    {
        $file = $this->path.'/routes/internal.php';

        return is_file($file) ? $file : null;
    }

    /** Absolute path to the module's live-update channel rules (routes/channels.php), if it has one. */
    public function channelsFile(): ?string
    {
        $file = $this->path.'/routes/channels.php';

        return is_file($file) ? $file : null;
    }

    /** Absolute path to the module's migrations directory, if it has one. */
    public function migrationsPath(): ?string
    {
        $dir = $this->path.'/Database/Migrations';

        return is_dir($dir) ? $dir : null;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    private static function stringList(array $data, string $field, string $path): array
    {
        $value = $data[$field] ?? [];
        if (! is_array($value) || array_filter($value, static fn ($v): bool => ! is_string($v)) !== []) {
            throw new InvalidArgumentException("\"{$field}\" in {$path} must be a list of strings.");
        }

        /** @var list<string> */
        return array_values($value);
    }
}
