<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 48A (ADR-0139): where a workspace is on the way to real use.
 * setup = sample information only; ready = real information may be imported; live = in daily use.
 * Existing workspaces are live, so nothing they do today changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('groups', function (Blueprint $table): void {
            $table->string('stage', 8)->default('live');
            $table->timestampTz('stage_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('groups', function (Blueprint $table): void {
            $table->dropColumn(['stage', 'stage_at']);
        });
    }
};
