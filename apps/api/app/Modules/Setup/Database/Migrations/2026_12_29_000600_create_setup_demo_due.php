<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Sprint 30A (ADR-0078): demo hubs from the website nobody kept are paused after three days (no personal data). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('setup_demo_due', function (Blueprint $table): void {
            $table->uuid('group_id')->primary();
            $table->date('pause_on')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('setup_demo_due');
    }
};
