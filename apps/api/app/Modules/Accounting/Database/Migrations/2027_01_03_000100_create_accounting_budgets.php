<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 35B (ADR-0097): a budget per company per financial year, month by month per account.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('acc_budgets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->date('year_from'); // first day of the financial year
            $table->string('name', 80);
            $table->uuid('created_by')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'year_from']);
        });
        Rls::enable('acc_budgets', companyScoped: true);

        Schema::create('acc_budget_lines', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('budget_id');
            $table->uuid('account_id');
            $table->unsignedTinyInteger('month'); // 1 = first month of the financial year
            $table->bigInteger('amount_minor'); // positive: income earned or cost spent
            $table->unique(['budget_id', 'account_id', 'month']);
            $table->foreign('budget_id')->references('id')->on('acc_budgets')->cascadeOnDelete();
            $table->foreign('account_id')->references('id')->on('acc_accounts');
        });
        Rls::enable('acc_budget_lines', companyScoped: true);
    }

    public function down(): void
    {
        Schema::dropIfExists('acc_budget_lines');
        Schema::dropIfExists('acc_budgets');
    }
};
