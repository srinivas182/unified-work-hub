<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Sprint 31B (ADR-0083): the public status page: cell checks every minute, and incidents HQ writes. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hq_cell_checks', function (Blueprint $table): void {
            $table->string('cell', 40)->primary();
            $table->boolean('ok');
            $table->unsignedInteger('failures')->default(0); // in a row
            $table->unsignedInteger('response_ms')->nullable();
            $table->timestamp('checked_at');
            $table->timestamp('down_since')->nullable();
        });
        Schema::create('hq_incidents', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('title', 120);
            $table->string('status', 16); // investigating, identified, monitoring, resolved
            $table->string('impact', 10); // minor, major
            $table->jsonb('cells'); // which cells it affects; [] for all
            $table->jsonb('updates'); // [{at, status, message}]
            $table->timestamp('started_at');
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['resolved_at', 'started_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hq_incidents');
        Schema::dropIfExists('hq_cell_checks');
    }
};
