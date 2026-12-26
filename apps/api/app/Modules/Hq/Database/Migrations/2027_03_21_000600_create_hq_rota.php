<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Sprint 52 (ADR-0145): who is on support duty each day of the launch. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hq_rota', function (Blueprint $table): void {
            $table->date('on_date')->primary();
            $table->foreignUuid('primary_id')->constrained('hq_staff');
            $table->foreignUuid('backup_id')->nullable()->constrained('hq_staff');
            $table->string('note', 200)->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hq_rota');
    }
};
