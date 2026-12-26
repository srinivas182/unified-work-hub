<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Sprint 49A (ADR-0141): when each workspace went live, for the pilot board. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cp_groups', function (Blueprint $table): void {
            $table->timestampTz('went_live_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('cp_groups', function (Blueprint $table): void {
            $table->dropColumn('went_live_at');
        });
    }
};
