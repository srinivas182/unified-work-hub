<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 34B (ADR-0094): VAT periods and VAT201 returns from the books.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('acc_books', function (Blueprint $table): void {
            $table->char('vat_category', 1)->nullable(); // A, B or C (SARS submission category); null until chosen
        });

        Schema::create('acc_vat_returns', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->date('period_from');
            $table->date('period_to');
            $table->jsonb('fields'); // the VAT201 fields as submitted, in cents
            $table->bigInteger('payable_minor'); // positive: pay SARS; negative: SARS owes the company
            $table->uuid('entry_id')->nullable(); // the journal that moves VAT to the VAT control account
            $table->string('reference', 60)->nullable(); // the eFiling reference, if typed
            $table->uuid('submitted_by');
            $table->timestamp('submitted_at');
            $table->timestamps();
            $table->unique(['company_id', 'period_to']);
        });
        Rls::enable('acc_vat_returns', companyScoped: true);
    }

    public function down(): void
    {
        Schema::dropIfExists('acc_vat_returns');
        Schema::table('acc_books', function (Blueprint $table): void {
            $table->dropColumn('vat_category');
        });
    }
};
