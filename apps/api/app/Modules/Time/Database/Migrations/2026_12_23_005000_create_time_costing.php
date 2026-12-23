<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 24C (ADR-0056): live cost against budget and billable hours to
 * invoices. Rates per person (cost and bill, per hour), budgets on jobs, and
 * each entry keeps the rates it was logged at.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('time_rates', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('user_id')->nullable(); // null: the company's default
            $table->unsignedBigInteger('cost_rate_minor')->nullable();
            $table->unsignedBigInteger('bill_rate_minor')->nullable();
            $table->uuid('updated_by');
            $table->timestamps();
            $table->unique(['group_id', 'company_id', 'user_id']);
        });
        Rls::enable('time_rates', companyScoped: true);

        Schema::create('time_job_budgets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('job_id');
            $table->unsignedBigInteger('budget_minor')->nullable();
            $table->unsignedInteger('budget_minutes')->nullable();
            $table->unsignedSmallInteger('alert_percent')->default(80);
            $table->unsignedSmallInteger('alerted_percent')->default(0); // 0, the alert level, or 100
            $table->uuid('updated_by');
            $table->timestamps();
            $table->unique(['group_id', 'job_id']);
        });
        Rls::enable('time_job_budgets', companyScoped: true);

        Schema::table('time_entries', function (Blueprint $table): void {
            $table->unsignedBigInteger('cost_rate_minor')->nullable();
            $table->unsignedBigInteger('bill_rate_minor')->nullable();
            $table->uuid('invoice_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('time_entries', function (Blueprint $table): void {
            $table->dropColumn(['cost_rate_minor', 'bill_rate_minor', 'invoice_id']);
        });
        Schema::dropIfExists('time_job_budgets');
        Schema::dropIfExists('time_rates');
    }
};
