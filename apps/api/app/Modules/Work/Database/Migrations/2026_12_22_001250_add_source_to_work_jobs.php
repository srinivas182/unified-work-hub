<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where a job came from (an email, later a WhatsApp chat or a form), so the
 * job links back to it (Sprint 8). Expand only: nullable columns.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_jobs', function (Blueprint $table): void {
            $table->string('source_module', 30)->nullable();
            $table->uuid('source_id')->nullable();
            $table->string('source_label', 300)->nullable();
            $table->index(['source_module', 'source_id']);
        });
    }

    public function down(): void
    {
        Schema::table('work_jobs', function (Blueprint $table): void {
            $table->dropIndex(['source_module', 'source_id']);
            $table->dropColumn(['source_module', 'source_id', 'source_label']);
        });
    }
};
