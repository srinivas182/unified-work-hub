<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 27A (ADR-0067): how a job is billed: by the hour (the default), a
 * fixed fee billed once, or a monthly retainer, each in one step.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('time_job_budgets', function (Blueprint $table): void {
            $table->string('billing', 10)->default('hourly'); // hourly, fixed, retainer
            $table->unsignedBigInteger('fee_minor')->nullable();
            $table->uuid('fixed_invoice_id')->nullable();
            $table->string('retainer_through', 7)->nullable(); // Y-m billed up to
            $table->uuid('retainer_invoice_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('time_job_budgets', function (Blueprint $table): void {
            $table->dropColumn(['billing', 'fee_minor', 'fixed_invoice_id', 'retainer_through', 'retainer_invoice_id']);
        });
    }
};
