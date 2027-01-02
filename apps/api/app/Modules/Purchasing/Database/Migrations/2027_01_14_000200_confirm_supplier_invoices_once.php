<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint R3 (ADR-0169): the same supplier invoice can't be confirmed (and so
 * paid) twice. The inbox already warns before confirming; a partial unique
 * index closes the gap when two people confirm at the same moment.
 *
 * Backward compatible: duplicates confirmed before this are never deleted or
 * unconfirmed (the books may have them); the later copies are flagged with
 * `duplicate_of` (the first one) and left out of the index. Flagged copies
 * can't be paid until someone sorts them out.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchasing_supplier_invoices', function ($table): void {
            $table->uuid('duplicate_of')->nullable();
        });

        // The owner runs migrations; lift FORCE for this one update so it sees every workspace's rows, then put it back.
        DB::statement('ALTER TABLE purchasing_supplier_invoices NO FORCE ROW LEVEL SECURITY');
        DB::statement(<<<'SQL'
            UPDATE purchasing_supplier_invoices i SET duplicate_of = f.first_id
            FROM (
                SELECT id, first_value(id) OVER (PARTITION BY group_id, company_id, supplier_id, number_key ORDER BY confirmed_at NULLS LAST, created_at, id) AS first_id
                FROM purchasing_supplier_invoices
                WHERE status = 'confirmed' AND supplier_id IS NOT NULL AND number_key IS NOT NULL AND company_id IS NOT NULL
            ) f
            WHERE i.id = f.id AND f.first_id <> i.id
            SQL);
        DB::statement('ALTER TABLE purchasing_supplier_invoices FORCE ROW LEVEL SECURITY');

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX purchasing_invoices_confirmed_once ON purchasing_supplier_invoices (group_id, company_id, supplier_id, number_key)
            WHERE status = 'confirmed' AND duplicate_of IS NULL AND supplier_id IS NOT NULL AND number_key IS NOT NULL
            SQL);
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS purchasing_invoices_confirmed_once');
        Schema::table('purchasing_supplier_invoices', function ($table): void {
            $table->dropColumn('duplicate_of');
        });
    }
};
