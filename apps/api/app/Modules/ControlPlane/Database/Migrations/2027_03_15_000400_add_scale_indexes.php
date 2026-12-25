<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Sprint 47A-3 (ADR-0135): found by the 100,000-workspace scale test. The
 * finder and the HQ customer page joined addresses by workspace without an
 * index, and HQ's "name contains" search read every row.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');
        DB::statement('CREATE INDEX IF NOT EXISTS cp_hosts_group_id_index ON cp_hosts (group_id)');
        DB::statement('CREATE INDEX IF NOT EXISTS cp_groups_cell_id_index ON cp_groups (cell_id)');
        DB::statement('CREATE INDEX IF NOT EXISTS cp_finder_entries_group_id_index ON cp_finder_entries (group_id)');
        DB::statement('CREATE INDEX IF NOT EXISTS cp_groups_name_trgm ON cp_groups USING gin (name gin_trgm_ops)');
        DB::statement('CREATE INDEX IF NOT EXISTS cp_groups_slug_trgm ON cp_groups USING gin (slug gin_trgm_ops)');
        DB::statement('CREATE INDEX IF NOT EXISTS cp_hosts_host_trgm ON cp_hosts USING gin (host gin_trgm_ops)');
    }

    public function down(): void
    {
        foreach (['cp_hosts_group_id_index', 'cp_groups_cell_id_index', 'cp_finder_entries_group_id_index', 'cp_groups_name_trgm', 'cp_groups_slug_trgm', 'cp_hosts_host_trgm'] as $index) {
            DB::statement("DROP INDEX IF EXISTS {$index}");
        }
    }
};
