<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * RefreshDatabase, with migrations run as the schema owner (pgsql_owner) while
 * the tests themselves run as the application role, which cannot bypass
 * row-level security. Also loads test-only migrations (tests/Fixtures/migrations).
 */
trait RefreshDatabaseAsOwner
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    protected function migrateFreshUsing()
    {
        return [
            '--database' => 'pgsql_owner',
            '--drop-views' => true,
            '--drop-types' => true,
            '--seed' => false,
        ];
    }

    /**
     * @return void
     */
    protected function beforeRefreshingDatabase()
    {
        $this->app->make('migrator')->path(base_path('tests/Fixtures/migrations'));
    }
}
