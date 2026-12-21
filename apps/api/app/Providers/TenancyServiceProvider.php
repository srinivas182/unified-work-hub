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
        // Jobs start and end without a tenant context. A job run inline (the
        // sync queue: tests, local development) gets the same clean start, and
        // the request's context is put back afterwards so the request carries on.
        $saved = [];
        Event::listen(JobProcessing::class, function (JobProcessing $event) use (&$saved): void {
            $tenancy = $this->app->make(TenantContextManager::class);
            if ($event->connectionName === 'sync') {
                $saved[] = $tenancy->current();
            }
            $tenancy->clear();
        });
        $finish = function (JobProcessed|JobExceptionOccurred $event) use (&$saved): void {
            $tenancy = $this->app->make(TenantContextManager::class);
            $tenancy->clear();
            if ($event->connectionName === 'sync' && $saved !== []) {
                $previous = array_pop($saved);
                if ($previous !== null) {
                    $tenancy->set($previous);
                }
            }
        };
        Event::listen(JobProcessed::class, $finish);
        Event::listen(JobExceptionOccurred::class, $finish);
    }
}
