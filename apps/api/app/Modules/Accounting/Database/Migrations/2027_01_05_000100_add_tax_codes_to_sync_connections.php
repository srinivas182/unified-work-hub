<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 36B (ADR-0100): the other system's own codes for 15%, zero-rated and
 * exempt sales, found when the sync is set up (Sage and QuickBooks number them per company).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('acc_sync_connections', function (Blueprint $table): void {
            $table->json('tax_codes')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('acc_sync_connections', function (Blueprint $table): void {
            $table->dropColumn('tax_codes');
        });
    }
};
