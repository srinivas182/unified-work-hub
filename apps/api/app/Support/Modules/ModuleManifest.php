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
