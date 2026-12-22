<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Custom fields per job type (Sprint 15, ADR-0030). Expand-only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_job_types', function (Blueprint $table): void {
            $table->jsonb('fields')->default(DB::raw("'[]'::jsonb")); // [{key, label, type, required, options?, help?}]
        });
    }

    public function down(): void
    {
        Schema::table('work_job_types', function (Blueprint $table): void {
            $table->dropColumn('fields');
        });
    }
};
