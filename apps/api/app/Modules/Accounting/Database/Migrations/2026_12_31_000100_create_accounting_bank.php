<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 33A (ADR-0090): bank accounts and their statement lines. Lines come
 * from imported statements (and bank feeds in 33C); each is matched to the
 * books in 33B. A line's fingerprint stops the same transaction coming in twice,
 * even from overlapping statements.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('acc_bank_accounts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('account_id'); // the bank account in the chart
            $table->string('bank', 20); // fnb, absa, standard, nedbank, capitec, investec, tyme, discovery, other
            $table->string('name', 80);
            $table->string('number_last4', 4)->nullable();
            $table->timestamps();
            $table->unique('account_id');
            $table->foreign('account_id')->references('id')->on('acc_accounts');
        });
        Rls::enable('acc_bank_accounts', companyScoped: true);

        Schema::create('acc_bank_imports', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('bank_account_id');
            $table->string('source', 10); // csv, ofx, feed
            $table->string('file_name', 160)->nullable();
            $table->unsignedInteger('added');
            $table->unsignedInteger('duplicates');
            $table->date('date_from')->nullable();
            $table->date('date_to')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamp('created_at');
            $table->foreign('bank_account_id')->references('id')->on('acc_bank_accounts');
        });
        Rls::enable('acc_bank_imports', companyScoped: true);

        Schema::create('acc_bank_lines', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('bank_account_id');
            $table->uuid('import_id')->nullable();
            $table->date('date');
            $table->string('description', 300);
            $table->string('reference', 120)->nullable();
            $table->bigInteger('amount_minor'); // money in is positive, money out negative
            $table->bigInteger('balance_minor')->nullable();
            $table->char('fingerprint', 64);
            $table->string('status', 10)->default('new'); // new, matched, ignored
            $table->uuid('entry_id')->nullable(); // the ledger entry it's matched to (33B)
            $table->uuid('matched_by')->nullable();
            $table->timestamp('matched_at')->nullable();
            $table->string('note', 200)->nullable();
            $table->timestamps();
            $table->unique(['bank_account_id', 'fingerprint']);
            $table->index(['group_id', 'company_id', 'bank_account_id', 'status', 'date']);
            $table->foreign('bank_account_id')->references('id')->on('acc_bank_accounts');
        });
        Rls::enable('acc_bank_lines', companyScoped: true);
    }

    public function down(): void
    {
        Schema::dropIfExists('acc_bank_lines');
        Schema::dropIfExists('acc_bank_imports');
        Schema::dropIfExists('acc_bank_accounts');
    }
};
