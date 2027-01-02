<?php

declare(strict_types=1);

namespace App\Providers;

use App\Support\Tenancy\QueuedFrom;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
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
        $this->app->singleton(QueuedFrom::class);
    }

    public function boot(): void
    {
        // Jobs start and end without a tenant context. A job run inline (the
        // sync queue: tests, local development) gets the same clean start, and
        // the request's context is put back afterwards so the request carries on.
        // Each queued job is labelled with the workspace that dispatched it
        // (QueuedFrom): a label for the job's output, not a tenant context.
        Queue::createPayloadUsing(fn (): array => ['uwh_group' => $this->app->make(TenantContextManager::class)->current()?->groupId]);
        $saved = [];
        $savedFrom = [];
        Event::listen(JobProcessing::class, function (JobProcessing $event) use (&$saved, &$savedFrom): void {
            $tenancy = $this->app->make(TenantContextManager::class);
            $from = $this->app->make(QueuedFrom::class);
            if ($event->connectionName === 'sync') {
                $saved[] = $tenancy->current();
                $savedFrom[] = $from->groupId();
            }
            $tenancy->clear();
            $group = $event->job->payload()['uwh_group'] ?? null;
            $from->set(is_string($group) && $group !== '' ? $group : null);
        });
        $finish = function (JobProcessed|JobExceptionOccurred $event) use (&$saved, &$savedFrom): void {
            $tenancy = $this->app->make(TenantContextManager::class);
            $tenancy->clear();
            $from = $this->app->make(QueuedFrom::class);
            $from->set($event->connectionName === 'sync' && $savedFrom !== [] ? array_pop($savedFrom) : null);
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
