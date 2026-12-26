<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Sprint 51 (ADR-0144): launch checks HQ confirms with evidence (outside pen test, recovery drill, load test, lawyer review). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hq_launch_checks', function (Blueprint $table): void {
            $table->string('key', 40)->primary();
            $table->boolean('done')->default(false);
            $table->string('note', 1000)->nullable();
            $table->string('link', 500)->nullable();
            $table->string('done_by', 120)->nullable();
            $table->timestampTz('done_at')->nullable();
            $table->timestampTz('started_at')->nullable(); // e.g. when the load test was last started from HQ
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hq_launch_checks');
    }
};
