<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 33B (ADR-0091): matching bank lines to the books, and rules for the
 * lines that come every month. Additive: new nullable columns and a new table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('acc_bank_lines', function (Blueprint $table): void {
            // existing (a ledger entry already there), invoice, supplier_invoice, account, rule, transfer
            $table->string('match_type', 20)->nullable();
            $table->uuid('match_ref')->nullable(); // the payment, supplier invoice or rule behind the match
            $table->uuid('transfer_line_id')->nullable(); // the other side of a transfer between our accounts
            $table->index(['group_id', 'company_id', 'entry_id']);
        });

        Schema::create('acc_bank_rules', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->string('name', 80);
            $table->string('contains', 80); // matched against the description and reference, case ignored
            $table->string('direction', 3)->default('any'); // in, out, any
            $table->bigInteger('min_minor')->nullable(); // amounts as positive cents
            $table->bigInteger('max_minor')->nullable();
            $table->uuid('account_id');
            $table->boolean('vat')->default(false); // amounts include VAT at the standard rate
            $table->boolean('auto')->default(true); // match by itself when a statement comes in
            $table->unsignedInteger('times_used')->default(0);
            $table->uuid('created_by')->nullable();
            $table->timestamps();
            $table->foreign('account_id')->references('id')->on('acc_accounts');
        });
        Rls::enable('acc_bank_rules', companyScoped: true);
    }

    public function down(): void
    {
        Schema::dropIfExists('acc_bank_rules');
        Schema::table('acc_bank_lines', function (Blueprint $table): void {
            $table->dropIndex(['group_id', 'company_id', 'entry_id']);
            $table->dropColumn(['match_type', 'match_ref', 'transfer_line_id']);
        });
    }
};
