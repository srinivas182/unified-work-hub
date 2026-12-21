<?php

declare(strict_types=1);

namespace App\Providers;

use App\Support\Modules\ModuleRegistry;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Boots every module declared in `app/Modules/*\/module.json`.
 *
 * For each module it registers the module's service providers, loads its
 * migrations, and mounts its routes under the versioned API prefix `/api/v1`
 * with the `api` middleware group. Modules never register themselves.
 */
final class ModuleServiceProvider extends ServiceProvider
{
    public const API_PREFIX = 'api/v1';

    public function register(): void
    {
        $this->app->singleton(ModuleRegistry::class, fn (): ModuleRegistry => new ModuleRegistry(app_path('Modules')));

        foreach ($this->app->make(ModuleRegistry::class)->all() as $module) {
            foreach ($module->providers as $provider) {
                $this->app->register($provider);
            }
        }
    }

    public function boot(ModuleRegistry $modules): void
    {
        foreach ($modules->all() as $module) {
            if (($migrations = $module->migrationsPath()) !== null) {
                $this->loadMigrationsFrom($migrations);
            }

            if (($routes = $module->routesFile()) !== null && ! $this->app->routesAreCached()) {
                Route::prefix(self::API_PREFIX)
                    ->middleware('api')
                    ->name('api.v1.')
                    ->group($routes);
            }
        }
    }
}
