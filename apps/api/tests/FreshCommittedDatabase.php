<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabaseState;

/**
 * For performance tests (ADR-0111): a freshly migrated database whose writes
 * are committed, as in production.
 *
 * RefreshDatabase wraps each test in one transaction. With a big load that
 * makes every read check thousands of uncommitted rows from nested
 * savepoints, which in Sprint 39C made a 60 000-line report about 25 times
 * slower than the same rows committed. Timings taken that way overstate the
 * real cost, so performance tests migrate fresh and commit instead.
 */
trait FreshCommittedDatabase
{
    protected function setUpFreshCommittedDatabase(): void
    {
        $this->app->make('migrator')->path(base_path('tests/Fixtures/migrations'));
        $this->artisan('migrate:fresh', ['--database' => 'pgsql_owner', '--drop-views' => true, '--drop-types' => true, '--seed' => false]);
        $this->app[Kernel::class]->setArtisan(null);
        // Whatever runs next in this process starts from a clean schema again.
        $this->beforeApplicationDestroyed(function (): void {
            RefreshDatabaseState::$migrated = false;
        });
    }
}
