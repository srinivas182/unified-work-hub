<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 33C (ADR-0092): a month reconciled and signed off per bank account,
 * and bank feeds that bring transactions in by themselves.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('acc_bank_reconciliations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('bank_account_id');
            $table->date('month_end');
            $table->bigInteger('statement_balance_minor');
            $table->bigInteger('books_balance_minor');
            $table->bigInteger('unpresented_minor');
            $table->unsignedInteger('matched');
            $table->unsignedInteger('auto_matched');
            $table->uuid('signed_by');
            $table->timestamp('signed_at');
            $table->string('note', 200)->nullable();
            $table->timestamps();
            $table->unique(['bank_account_id', 'month_end']);
            $table->foreign('bank_account_id')->references('id')->on('acc_bank_accounts');
        });
        Rls::enable('acc_bank_reconciliations', companyScoped: true);

        Schema::create('acc_bank_feeds', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('bank_account_id')->unique();
            $table->string('provider', 20); // stitch
            $table->text('refresh_token'); // encrypted
            $table->string('external_account_id', 200)->nullable();
            $table->string('status', 20); // connected, reconnect
            $table->timestamp('last_synced_at')->nullable();
            $table->string('last_error', 300)->nullable();
            $table->uuid('connected_by')->nullable();
            $table->timestamps();
            $table->foreign('bank_account_id')->references('id')->on('acc_bank_accounts');
        });
        Rls::enable('acc_bank_feeds', companyScoped: true);

        // Which workspaces have feeds to fetch, for the scheduler (ids and times only, like other run lists).
        Schema::create('acc_bank_feed_runs', function (Blueprint $table): void {
            $table->uuid('feed_id')->primary();
            $table->uuid('group_id')->index();
            $table->timestamp('next_run_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('acc_bank_feed_runs');
        Schema::dropIfExists('acc_bank_feeds');
        Schema::dropIfExists('acc_bank_reconciliations');
    }
};
