<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/* Sprint 47A-2 (ADR-0134): moving a workspace between cells, step by step. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cp_group_moves', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->foreignUuid('from_cell_id')->constrained('cp_cells');
            $table->foreignUuid('to_cell_id')->constrained('cp_cells');
            $table->string('status', 12)->default('waiting'); // waiting, copying, switching, done, failed
            $table->jsonb('steps')->default('[]');
            $table->jsonb('tables')->default('{}'); // rows per table, as exported
            $table->bigInteger('bytes')->nullable();
            $table->string('error', 500)->nullable();
            $table->string('requested_by', 120)->nullable();
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('finished_at')->nullable();
            $table->timestampsTz();
            $table->index(['group_id', 'created_at']);
        });
        // Only one move at a time for a workspace.
        DB::statement("create unique index cp_group_moves_one_open on cp_group_moves (group_id) where status in ('waiting', 'copying', 'switching')");
        Schema::table('cp_cells', function (Blueprint $table): void {
            $table->boolean('move_group_when_ready')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('cp_cells', function (Blueprint $table): void {
            $table->dropColumn('move_group_when_ready');
        });
        Schema::dropIfExists('cp_group_moves');
    }
};
