<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which tiles each person shows on each dashboard (Sprint 20B): a map from
 * view (me, team, company, group) to tile keys, in order. Empty = defaults.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('home_preferences', function (Blueprint $table): void {
            $table->jsonb('dashboard_tiles')->default('{}');
        });
    }

    public function down(): void
    {
        Schema::table('home_preferences', function (Blueprint $table): void {
            $table->dropColumn('dashboard_tiles');
        });
    }
};
