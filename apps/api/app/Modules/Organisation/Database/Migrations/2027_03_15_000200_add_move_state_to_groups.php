<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 47A-2 (ADR-0134): a workspace being moved to another cell is
 * read-only for the few minutes of the copy; "moved" refuses traffic that
 * still reaches the old cell.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('groups', function (Blueprint $table): void {
            $table->string('move_state', 10)->nullable(); // moving, moved
            $table->timestampTz('move_state_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('groups', function (Blueprint $table): void {
            $table->dropColumn(['move_state', 'move_state_at']);
        });
    }
};
