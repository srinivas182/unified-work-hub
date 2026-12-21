<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Row-level security helpers for migrations: the second isolation layer.
 *
 * Every tenant-owned table calls `Rls::enable()` in its migration. Policies use
 * `current_setting(..., true)` so a missing context yields no rows rather than an
 * error (verified in Sprint 2; see docs/architecture/tenancy-and-isolation.md).
 * `FORCE` applies the policies to the table owner too; the application role
 * (`uwh_app`) cannot bypass them.
 */
final class Rls
{
    /**
     * @param  string  $groupColumn  Column holding the group id (`id` for the groups table itself).
     */
    public static function enable(string $table, bool $companyScoped = false, string $groupColumn = 'group_id'): void
    {
        self::assertIdentifier($table);
        self::assertIdentifier($groupColumn);

        DB::statement("ALTER TABLE \"{$table}\" ENABLE ROW LEVEL SECURITY");
        DB::statement("ALTER TABLE \"{$table}\" FORCE ROW LEVEL SECURITY");
        DB::statement(<<<SQL
            CREATE POLICY tenant_isolation ON "{$table}"
              USING ("{$groupColumn}" = NULLIF(current_setting('app.group_id', true), '')::uuid)
              WITH CHECK ("{$groupColumn}" = NULLIF(current_setting('app.group_id', true), '')::uuid)
            SQL);

        if ($companyScoped) {
            DB::statement(<<<SQL
                CREATE POLICY company_isolation ON "{$table}" AS RESTRICTIVE
                  USING (company_id = ANY (string_to_array(NULLIF(current_setting('app.company_ids', true), ''), ',')::uuid[]))
                  WITH CHECK (company_id = ANY (string_to_array(NULLIF(current_setting('app.company_ids', true), ''), ',')::uuid[]))
                SQL);
        }
    }

    public static function disable(string $table): void
    {
        self::assertIdentifier($table);

        DB::statement("DROP POLICY IF EXISTS company_isolation ON \"{$table}\"");
        DB::statement("DROP POLICY IF EXISTS tenant_isolation ON \"{$table}\"");
        DB::statement("ALTER TABLE \"{$table}\" NO FORCE ROW LEVEL SECURITY");
        DB::statement("ALTER TABLE \"{$table}\" DISABLE ROW LEVEL SECURITY");
    }

    private static function assertIdentifier(string $table): void
    {
        if (preg_match('/^[a-z_][a-z0-9_]{0,62}$/', $table) !== 1) {
            throw new InvalidArgumentException("Invalid table name \"{$table}\".");
        }
    }
}
