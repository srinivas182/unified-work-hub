<?php

declare(strict_types=1);

namespace App\Support\Modules;

use InvalidArgumentException;
use JsonException;

/**
 * Discovers modules from their manifests.
 *
 * Every directory in `app/Modules` with a `module.json` is a module. Discovery
 * is deterministic (sorted by key) and validates that keys are unique, so a
 * misconfigured module fails fast at boot rather than behaving unpredictably.
 */
final class ModuleRegistry
{
    /** @var array<string, ModuleManifest>|null */
    private ?array $modules = null;

    public function __construct(private readonly string $modulesPath) {}

    /**
     * All discovered modules, keyed by module key.
     *
     * @return array<string, ModuleManifest>
     */
    public function all(): array
    {
        return $this->modules ??= $this->discover();
    }

    /**
     * Modules loaded by a deployment role (`cell` or `control-plane`).
     *
     * @return array<string, ModuleManifest>
     */
    public function forRole(string $role): array
    {
        return array_filter($this->all(), static fn (ModuleManifest $module): bool => $module->runsIn($role));
    }

    public function get(string $key): ?ModuleManifest
    {
        return $this->all()[$key] ?? null;
    }

    public function has(string $key): bool
    {
        return isset($this->all()[$key]);
    }

    /**
     * Every permission declared by every module.
     *
     * @return list<string>
     */
    public function permissions(): array
    {
        $permissions = [];
        foreach ($this->all() as $module) {
            array_push($permissions, ...$module->permissions);
        }
        sort($permissions);

        return $permissions;
    }

    /**
     * @return array<string, ModuleManifest>
     */
    private function discover(): array
    {
        $modules = [];
        $files = glob($this->modulesPath.'/*/module.json') ?: [];

        foreach ($files as $file) {
            try {
                $data = json_decode((string) file_get_contents($file), true, 32, JSON_THROW_ON_ERROR);
            } catch (JsonException $e) {
                throw new InvalidArgumentException("Invalid JSON in {$file}: {$e->getMessage()}", previous: $e);
            }
            if (! is_array($data)) {
                throw new InvalidArgumentException("Module manifest {$file} must be a JSON object.");
            }

            /** @var array<string, mixed> $data */
            $manifest = ModuleManifest::fromArray($data, dirname($file));

            if (isset($modules[$manifest->key])) {
                throw new InvalidArgumentException("Duplicate module key \"{$manifest->key}\" in {$file}.");
            }
            $modules[$manifest->key] = $manifest;
        }

        ksort($modules);

        return $modules;
    }
}
