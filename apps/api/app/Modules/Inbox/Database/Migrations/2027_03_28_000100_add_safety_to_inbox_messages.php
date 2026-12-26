<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Sprint 54B (ADR-0152): phishing warnings on incoming email, and who reported it. Additive. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inbox_messages', function (Blueprint $table): void {
            $table->jsonb('safety')->nullable();
            $table->timestampTz('reported_at')->nullable();
            $table->uuid('reported_by')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('inbox_messages', function (Blueprint $table): void {
            $table->dropColumn(['safety', 'reported_at', 'reported_by']);
        });
    }
};
