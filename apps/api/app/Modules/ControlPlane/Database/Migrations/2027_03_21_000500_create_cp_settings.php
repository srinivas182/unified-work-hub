<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Sprint 52 (ADR-0145): control-plane switches HQ sets at launch, such as "sign-ups only to safeguarded cells". */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cp_settings', function (Blueprint $table): void {
            $table->string('key', 60)->primary();
            $table->string('value', 500);
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cp_settings');
    }
};
