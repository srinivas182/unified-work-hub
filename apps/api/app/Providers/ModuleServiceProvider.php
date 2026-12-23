<?php

declare(strict_types=1);

namespace App\Providers;

use App\Support\Modules\EnsureModuleOn;
use App\Support\Modules\ModuleManifest;
use App\Support\Modules\ModuleRegistry;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

/**
 * Boots the modules declared in `app/Modules/*\/module.json` that run in this
 * deployment's role (`UWH_ROLE`: `cell` or `control-plane`, see ADR-0015).
 *
 * For each module it registers the module's service providers, loads its
 * migrations, mounts its public routes under `/api/v1` (`api` middleware) and
 * its internal routes under `/internal/v1` (`internal` middleware: signed
 * requests from the edge, cells or the control plane only). Live-update
 * channel rules come from each module's `routes/channels.php`.
 */
final class ModuleServiceProvider extends ServiceProvider
{
    public const API_PREFIX = 'api/v1';

    public const INTERNAL_PREFIX = 'internal/v1';

    public function register(): void
    {
        $this->app->singleton(ModuleRegistry::class, fn (): ModuleRegistry => new ModuleRegistry(app_path('Modules')));

        foreach ($this->modules() as $module) {
            foreach ($module->providers as $provider) {
                $this->app->register($provider);
            }
        }
    }

    public function boot(): void
    {
        // Tests use one database for both roles' tables; deployments only migrate their own role.
        $migrating = (bool) config('uwh.load_all_migrations')
            ? $this->app->make(ModuleRegistry::class)->all()
            : $this->modules();
        foreach ($migrating as $module) {
            if (($migrations = $module->migrationsPath()) !== null) {
                $this->loadMigrationsFrom($migrations);
            }
        }

        $this->registerChannels();

        foreach ($this->modules() as $module) {
            if ($this->app->routesAreCached()) {
                continue;
            }

            if (($routes = $module->routesFile()) !== null) {
                $before = count(Route::getRoutes()->getRoutes());
                Route::prefix(self::API_PREFIX)->middleware('api')->name('api.v1.')->group($routes);
                if ($module->canSwitchOff()) {
                    // A company that switched the module off can't use it (ADR-0065).
                    foreach (array_slice(Route::getRoutes()->getRoutes(), $before) as $route) {
                        $route->middleware(EnsureModuleOn::class.':'.$module->key);
                    }
                }
            }

            if (($internal = $module->internalRoutesFile()) !== null) {
                Route::prefix(self::INTERNAL_PREFIX)->middleware('internal')->name('internal.v1.')->group($internal);
            }
        }
    }

    /**
     * Defines who may join each live-update channel, on the current
     * broadcaster. Public so tests can re-run it after switching broadcaster.
     */
    public function registerChannels(): void
    {
        foreach ($this->modules() as $module) {
            if (($channels = $module->channelsFile()) !== null) {
                require $channels;
            }
        }
    }

    /**
     * @return array<string, ModuleManifest>
     */
    private function modules(): array
    {
        $role = (string) config('uwh.role');
        if (! in_array($role, ModuleManifest::ROLES, true)) {
            throw new InvalidArgumentException('UWH_ROLE must be one of: '.implode(', ', ModuleManifest::ROLES).". Got \"{$role}\".");
        }

        return $this->app->make(ModuleRegistry::class)->forRole($role);
    }
}
