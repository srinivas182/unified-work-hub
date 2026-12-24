<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 34C (ADR-0095): statements each month on a chosen day. The run list
 * holds only ids and a date, like the other scheduler lists.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('billing_settings', function (Blueprint $table): void {
            $table->unsignedTinyInteger('statement_day')->nullable(); // 1–28; null: statements only by hand
        });
        Schema::create('billing_statement_due', function (Blueprint $table): void {
            $table->uuid('company_id')->primary();
            $table->uuid('group_id')->index();
            $table->date('next_run_on')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_statement_due');
        Schema::table('billing_settings', function (Blueprint $table): void {
            $table->dropColumn('statement_day');
        });
    }
};
