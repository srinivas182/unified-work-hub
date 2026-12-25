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

    /** @var array<string, array{label: string, scope: 'group'|'company', sensitive: bool, module: string}>|null */
    private ?array $details = null;

    /** @var list<string> */
    private readonly array $paths;

    /** Modules are discovered in `app/Modules`; tests can add a folder of sample modules. */
    public function __construct(string $modulesPath, string ...$morePaths)
    {
        $this->paths = [$modulesPath, ...array_values($morePaths)];
    }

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
     * Every public API scope, by module order (Sprint 45B, ADR-0128).
     *
     * @return array<string, array{module: string, label: string, routes: list<string>}>
     */
    public function publicApi(): array
    {
        $scopes = [];
        foreach ($this->all() as $module) {
            foreach ($module->publicApi as $scope => $def) {
                $scopes[$scope] = ['module' => $module->key, ...$def];
            }
        }

        return $scopes;
    }

    /**
     * The scope that opens each route to API keys.
     *
     * @return array<string, string>
     */
    public function publicRoutes(): array
    {
        $routes = [];
        foreach ($this->publicApi() as $scope => $def) {
            foreach ($def['routes'] as $route) {
                $routes[$route] ??= $scope;
            }
        }

        return $routes;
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
     * Label, scope and sensitivity for every permission, keyed by permission.
     *
     * @return array<string, array{label: string, scope: 'group'|'company', sensitive: bool, module: string}>
     */
    public function permissionDetails(): array
    {
        if ($this->details !== null) {
            return $this->details;
        }
        $details = [];
        foreach ($this->all() as $module) {
            foreach ($module->permissionDetails as $permission => $detail) {
                $details[$permission] = [...$detail, 'module' => $module->key];
            }
        }
        ksort($details);

        return $this->details = $details;
    }

    /**
     * Plain-language labels for every audit log action.
     *
     * @return array<string, string>
     */
    public function auditEvents(): array
    {
        $events = [];
        foreach ($this->all() as $module) {
            $events = [...$events, ...$module->auditEvents];
        }
        ksort($events);

        return $events;
    }

    public function hasPermission(string $permission): bool
    {
        return isset($this->permissionDetails()[$permission]);
    }

    /**
     * Permissions all modules give a system role by default.
     *
     * @return list<string>
     */
    public function roleDefaults(string $roleKey): array
    {
        $permissions = [];
        foreach ($this->all() as $module) {
            array_push($permissions, ...($module->roleDefaults[$roleKey] ?? []));
        }
        $permissions = array_values(array_unique($permissions));
        sort($permissions);

        return $permissions;
    }

    /**
     * @return array<string, ModuleManifest>
     */
    private function discover(): array
    {
        $modules = [];
        $files = [];
        foreach ($this->paths as $path) {
            array_push($files, ...(glob($path.'/*/module.json') ?: []));
        }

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
        self::checkDependencies($modules);

        return $modules;
    }

    /**
     * Every dependency must exist; a core module (always on) can't depend on
     * one that can be switched off; and there are no cycles.
     *
     * @param  array<string, ModuleManifest>  $modules
     */
    private static function checkDependencies(array $modules): void
    {
        foreach ($modules as $m) {
            foreach ($m->dependsOn as $key) {
                if (! isset($modules[$key])) {
                    throw new InvalidArgumentException("Module \"{$m->key}\" depends on \"{$key}\", which isn't installed.");
                }
                if ($m->core && ! $modules[$key]->core) {
                    throw new InvalidArgumentException("Core module \"{$m->key}\" can't depend on \"{$key}\", which can be switched off.");
                }
            }
        }
        $visit = static function (string $key, array $path) use (&$visit, $modules): void {
            if (in_array($key, $path, true)) {
                throw new InvalidArgumentException('Modules depend on each other in a circle: '.implode(' → ', [...$path, $key]).'.');
            }
            foreach ($modules[$key]->dependsOn as $next) {
                $visit($next, [...$path, $key]);
            }
        };
        foreach (array_keys($modules) as $key) {
            $visit($key, []);
        }
    }

    /**
     * Modules that need this one (directly or through others).
     *
     * @return list<string>
     */
    public function dependents(string $key): array
    {
        $out = [];
        foreach ($this->all() as $m) {
            if ($m->key !== $key && in_array($key, $this->requires($m->key), true)) {
                $out[] = $m->key;
            }
        }

        return $out;
    }

    /**
     * Everything this module needs, directly or through others.
     *
     * @return list<string>
     */
    public function requires(string $key): array
    {
        $out = [];
        $queue = $this->get($key)->dependsOn ?? [];
        while ($queue !== []) {
            $next = array_shift($queue);
            if (! in_array($next, $out, true)) {
                $out[] = $next;
                array_push($queue, ...($this->get($next)->dependsOn ?? []));
            }
        }

        return $out;
    }
}
