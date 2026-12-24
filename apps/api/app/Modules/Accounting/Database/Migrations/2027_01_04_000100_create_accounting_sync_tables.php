<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 36A (ADR-0099): two-way sync with another accounting system. One
 * connection per company, a link for every record that exists on both sides
 * (so nothing is captured twice), and things that need a person to look.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('acc_sync_connections', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id')->unique();
            $table->string('provider', 20); // xero, sage, quickbooks
            $table->string('tenant_id', 100)->nullable(); // the organisation in the other system
            $table->string('tenant_name', 200)->nullable();
            $table->text('refresh_token'); // encrypted
            $table->string('status', 20); // choose (pick an organisation), setup, connected, reconnect
            $table->date('start_on')->nullable(); // only documents from this date sync
            $table->boolean('send')->default(true); // invoices and payments made here go there
            $table->boolean('bring')->default(true); // invoices and payments made there come here
            $table->string('sales_account', 100)->nullable(); // the other system's income account (code)
            $table->string('bank_account', 100)->nullable(); // the other system's bank account for payments (id)
            $table->string('bank_account_name', 200)->nullable();
            $table->timestamp('invoices_pulled_at')->nullable();
            $table->timestamp('payments_pulled_at')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->string('last_error', 300)->nullable();
            $table->uuid('connected_by')->nullable();
            $table->timestamps();
        });
        Rls::enable('acc_sync_connections', companyScoped: true);

        Schema::create('acc_sync_links', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->string('provider', 20);
            $table->string('kind', 20); // contact, invoice, credit_note, payment
            $table->string('local_id', 100);
            $table->string('remote_id', 100);
            $table->string('origin', 10); // here (sent), there (brought), both (matched)
            $table->string('label', 200)->nullable(); // number or name, for the activity list
            $table->bigInteger('amount_minor')->nullable();
            $table->timestamp('synced_at');
            $table->unique(['company_id', 'provider', 'kind', 'local_id']);
            $table->unique(['company_id', 'provider', 'kind', 'remote_id']);
            $table->index(['company_id', 'synced_at']);
        });
        Rls::enable('acc_sync_links', companyScoped: true);

        Schema::create('acc_sync_issues', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->string('provider', 20);
            $table->string('kind', 30); // send_failed, voided_there, payment_deleted_there
            $table->string('key', 140); // one open issue per thing
            $table->string('label', 200);
            $table->string('message', 500);
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'key']);
        });
        Rls::enable('acc_sync_issues', companyScoped: true);

        // Which workspaces have syncs to run, for the scheduler (ids and times only, like other run lists).
        Schema::create('acc_sync_runs', function (Blueprint $table): void {
            $table->uuid('connection_id')->primary();
            $table->uuid('group_id')->index();
            $table->timestamp('next_run_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('acc_sync_runs');
        Schema::dropIfExists('acc_sync_issues');
        Schema::dropIfExists('acc_sync_links');
        Schema::dropIfExists('acc_sync_connections');
    }
};
