<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 43C (ADR-0123): expense claims with a receipt photo, VAT, a
 * category and an optional job, approved through the group's approval
 * rules and marked paid by finance. Kilometres in the person's own car are
 * claimed at the company's rate per kilometre.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expense_claims', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('claimant_id');
            $table->string('kind', 6)->default('spend'); // spend, km
            $table->date('spent_on');
            $table->string('merchant', 120)->nullable();
            $table->string('category', 20);
            $table->string('description', 300)->nullable();
            $table->bigInteger('amount_minor'); // what was paid, VAT included
            $table->bigInteger('vat_minor')->default(0); // VAT that can be claimed back
            $table->unsignedInteger('km_tenths')->nullable();
            $table->unsignedInteger('rate_minor')->nullable(); // per kilometre, when kind = km
            $table->uuid('job_id')->nullable();
            $table->string('receipt_path', 300)->nullable();
            $table->string('receipt_name', 160)->nullable();
            $table->string('no_receipt_reason', 200)->nullable();
            $table->string('status', 10)->default('submitted'); // submitted, approved, declined, paid, withdrawn
            $table->uuid('approval_request_id')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->date('paid_on')->nullable();
            $table->uuid('paid_by')->nullable();
            $table->string('paid_ref', 60)->nullable();
            $table->timestamps();
            $table->index(['group_id', 'company_id', 'status']);
            $table->index(['group_id', 'claimant_id', 'spent_on']);
        });
        Rls::enable('expense_claims', companyScoped: true);

        Schema::create('expense_settings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id')->unique();
            $table->unsignedInteger('km_rate_minor')->default(495); // SARS prescribed rate from 1 March 2026
            $table->bigInteger('receipt_over_minor')->default(0); // a receipt is needed above this amount
            $table->timestamps();
        });
        Rls::enable('expense_settings', companyScoped: true);
    }

    public function down(): void
    {
        Schema::dropIfExists('expense_settings');
        Schema::dropIfExists('expense_claims');
    }
};
