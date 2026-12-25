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
 * Settings are read once per query through scalar sub-selects (ADR-0111).
 * `FORCE` applies the policies to the table owner too; the application role
 * (`uwh_app`) cannot bypass them.
 */
final class Rls
{
    /**
     * @param  string  $groupColumn  Column holding the group id (`id` for the groups table itself).
     * @param  bool  $groupWideRows  With `$companyScoped`, rows with a null company_id belong to the whole group and stay visible.
     */
    public static function enable(string $table, bool $companyScoped = false, string $groupColumn = 'group_id', bool $groupWideRows = false): void
    {
        self::assertIdentifier($table);
        self::assertIdentifier($groupColumn);

        DB::statement("ALTER TABLE \"{$table}\" ENABLE ROW LEVEL SECURITY");
        DB::statement("ALTER TABLE \"{$table}\" FORCE ROW LEVEL SECURITY");
        DB::statement(<<<SQL
            CREATE POLICY tenant_isolation ON "{$table}"
              USING ("{$groupColumn}" = (SELECT NULLIF(current_setting('app.group_id', true), '')::uuid))
              WITH CHECK ("{$groupColumn}" = (SELECT NULLIF(current_setting('app.group_id', true), '')::uuid))
            SQL);

        if ($companyScoped) {
            $match = 'company_id = ANY ('.self::list('company_ids').')';
            $condition = $groupWideRows ? "(company_id IS NULL OR {$match})" : $match;
            DB::statement(<<<SQL
                CREATE POLICY company_isolation ON "{$table}" AS RESTRICTIVE
                  USING ({$condition})
                  WITH CHECK ({$condition})
                SQL);
        }
    }

    /**
     * Guests (ADR-0020) see only the records shared with them. Adds a
     * restrictive policy: in a company where the person is a guest, a row is
     * visible only if `$grantColumn` is one of their granted resource ids.
     * Use `id` on the shared table itself and the parent id (e.g. `job_id`)
     * on its child tables. The table must have `company_id`.
     */
    public static function guestAware(string $table, string $grantColumn = 'id'): void
    {
        self::assertIdentifier($table);
        self::assertIdentifier($grantColumn);
        $guestCompanies = self::list('guest_company_ids');
        $grants = self::list('grant_ids');

        DB::statement(<<<SQL
            CREATE POLICY guest_isolation ON "{$table}" AS RESTRICTIVE
              USING (
                NOT coalesce(company_id = ANY ({$guestCompanies}), false)
                OR coalesce("{$grantColumn}" = ANY ({$grants}), false)
              )
            SQL);
    }

    public static function disable(string $table): void
    {
        self::assertIdentifier($table);

        DB::statement("DROP POLICY IF EXISTS guest_isolation ON \"{$table}\"");
        DB::statement("DROP POLICY IF EXISTS company_isolation ON \"{$table}\"");
        DB::statement("DROP POLICY IF EXISTS tenant_isolation ON \"{$table}\"");
        DB::statement("ALTER TABLE \"{$table}\" NO FORCE ROW LEVEL SECURITY");
        DB::statement("ALTER TABLE \"{$table}\" DISABLE ROW LEVEL SECURITY");
    }

    /**
     * A comma-separated id list from a session setting, read once per query:
     * the scalar sub-select becomes an InitPlan instead of being parsed for
     * every row (ADR-0111). The outer cast keeps `= ANY (...)` an array match.
     */
    public static function list(string $setting): string
    {
        self::assertIdentifier($setting);

        return "(SELECT string_to_array(NULLIF(current_setting('app.{$setting}', true), ''), ',')::uuid[])::uuid[]";
    }

    /** A single id from a session setting, read once per query (ADR-0111). */
    public static function id(string $setting): string
    {
        self::assertIdentifier($setting);

        return "(SELECT NULLIF(current_setting('app.{$setting}', true), '')::uuid)";
    }

    private static function assertIdentifier(string $table): void
    {
        if (preg_match('/^[a-z_][a-z0-9_]{0,62}$/', $table) !== 1) {
            throw new InvalidArgumentException("Invalid table name \"{$table}\".");
        }
    }
}
