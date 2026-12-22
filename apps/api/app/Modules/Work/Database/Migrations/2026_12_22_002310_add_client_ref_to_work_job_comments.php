<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Offline phones (Sprint 12, ADR-0027): a comment written offline carries the
 * phone's own id, so sending it twice (when a reply was lost) adds it once.
 * Expand-only: a nullable column and a unique index.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_job_comments', function (Blueprint $table): void {
            $table->uuid('client_ref')->nullable();
            $table->unique(['job_id', 'client_ref']);
        });
    }

    public function down(): void
    {
        Schema::table('work_job_comments', function (Blueprint $table): void {
            $table->dropUnique(['job_id', 'client_ref']);
            $table->dropColumn('client_ref');
        });
    }
};
