<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 21A (ADR-0043): platform keys set in the HQ console instead of in
 * server files (Microsoft and Google apps, Meta, AI, transcription, Expo).
 * Values are encrypted; the control plane sends them to every cell.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hq_platform_settings', function (Blueprint $table): void {
            $table->string('key', 60)->primary();
            $table->text('value');
            $table->uuid('updated_by')->nullable();
            $table->timestampTz('updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hq_platform_settings');
    }
};
