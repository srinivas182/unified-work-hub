<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 21B (ADR-0044): a job can belong to a client, so the client's page
 * shows its jobs. Nullable and additive (expand only).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_jobs', function (Blueprint $table): void {
            $table->uuid('client_id')->nullable();
            $table->index(['group_id', 'client_id']);
        });
    }

    public function down(): void
    {
        Schema::table('work_jobs', function (Blueprint $table): void {
            $table->dropIndex(['group_id', 'client_id']);
            $table->dropColumn('client_id');
        });
    }
};
