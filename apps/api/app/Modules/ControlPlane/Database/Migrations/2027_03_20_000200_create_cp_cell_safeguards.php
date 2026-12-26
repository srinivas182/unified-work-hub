<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 48A (ADR-0139): what must be true before a cell holds real personal information (POPIA).
 * One row per confirmed safeguard; removing the row takes the confirmation back.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cp_cell_safeguards', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('cell_id')->constrained('cp_cells')->cascadeOnDelete();
            $table->string('key', 40);
            $table->string('note', 1000);
            $table->string('confirmed_by', 120);
            $table->timestampTz('confirmed_at');
            $table->timestampsTz();
            $table->unique(['cell_id', 'key']);
        });
        Schema::table('cp_groups', function (Blueprint $table): void {
            $table->string('stage', 8)->default('live');
        });
    }

    public function down(): void
    {
        Schema::table('cp_groups', function (Blueprint $table): void {
            $table->dropColumn('stage');
        });
        Schema::dropIfExists('cp_cell_safeguards');
    }
};
