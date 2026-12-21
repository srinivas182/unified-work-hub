<?php

declare(strict_types=1);

namespace App\Providers;

use App\Support\Tenancy\TenantContextManager;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/**
 * Wires the tenant context into the container and the queue.
 *
 * Queue workers are long-lived, so the context is cleared before and after
 * every job. Jobs that act for a tenant restore their context explicitly
 * (Sprint 6 adds a TenantAware job middleware).
 */
final class TenancyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Scoped: one instance per request or job, reset by Octane and queue workers.
        $this->app->scoped(
            TenantContextManager::class,
            fn (): TenantContextManager => new TenantContextManager(DB::connection()),
        );
    }

    public function boot(): void
    {
        $clear = function (): void {
            $this->app->make(TenantContextManager::class)->clear();
        };

        Event::listen(JobProcessing::class, $clear);
        Event::listen(JobProcessed::class, $clear);
        Event::listen(JobExceptionOccurred::class, $clear);
    }
}
