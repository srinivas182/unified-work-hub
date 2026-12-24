<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 32C (ADR-0088): where things land (an item's income account, a
 * supplier's cost account, the bank a payment method goes to), and anything
 * that couldn't post by itself, so nobody has to remember to check.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('acc_mappings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->string('kind', 16); // item, supplier, payment_method
            $table->string('ref', 40); // item or supplier id, or the method name
            $table->uuid('account_id');
            $table->timestamps();
            $table->unique(['company_id', 'kind', 'ref']);
            $table->foreign('account_id')->references('id')->on('acc_accounts');
        });
        Rls::enable('acc_mappings', companyScoped: true);

        Schema::create('acc_posting_issues', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->string('source_type', 30);
            $table->uuid('source_id');
            $table->string('label', 160);
            $table->string('problem', 300);
            $table->unsignedSmallInteger('tries')->default(1);
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'source_type', 'source_id']);
        });
        Rls::enable('acc_posting_issues', companyScoped: true);
    }

    public function down(): void
    {
        Schema::dropIfExists('acc_posting_issues');
        Schema::dropIfExists('acc_mappings');
    }
};
