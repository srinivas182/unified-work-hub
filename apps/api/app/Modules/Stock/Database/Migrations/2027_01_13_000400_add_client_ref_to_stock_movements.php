<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Sprint 40C (ADR-0114): parts used on a job from a phone with no signal are
 * sent later with the phone's own reference, so sending twice never takes
 * the parts off the van twice. Expand only.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE stock_movements ADD COLUMN client_ref uuid');
        DB::statement('CREATE UNIQUE INDEX stock_movements_client_ref ON stock_movements (company_id, client_ref, item_id) WHERE client_ref IS NOT NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS stock_movements_client_ref');
        DB::statement('ALTER TABLE stock_movements DROP COLUMN IF EXISTS client_ref');
    }
};
