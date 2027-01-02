<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Batch C (ADR-0171): invoices that repeat on a schedule, and deposit
 * invoices from an accepted quote. Expand-only: new tables and nullable or
 * defaulted columns, so the code before this keeps working.
 */
return new class extends Migration
{
    public function up(): void
    {
        // A repeat schedule: a snapshot of the invoice to make, how often, and what to do with it.
        Schema::create('billing_recurring_invoices', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('source_invoice_id')->nullable(); // the invoice "Repeat this invoice" was pressed on
            $table->uuid('client_id')->nullable();
            $table->jsonb('bill_to')->default('{}');
            $table->string('title', 160)->nullable();
            $table->boolean('prices_include_vat')->default(false);
            $table->text('notes')->nullable();
            $table->text('terms')->nullable();
            $table->jsonb('lines'); // the invoice lines to copy each time
            $table->unsignedSmallInteger('due_days')->default(30); // due this many days after each invoice's date
            $table->string('frequency', 10); // weekly, monthly, quarterly, yearly
            $table->unsignedTinyInteger('day_of_month')->nullable(); // 1-31; 29-31 fall on the last day of shorter months
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->unsignedInteger('max_count')->nullable();
            $table->string('mode', 10)->default('issue'); // issue, draft
            $table->boolean('send_email')->default(false);
            $table->string('email_to', 200)->nullable();
            $table->string('status', 10)->default('active'); // active, paused, stopped, finished
            $table->unsignedInteger('next_index')->default(0); // which date comes next (0 = the first)
            $table->date('next_on')->nullable();
            $table->unsignedInteger('made_count')->default(0);
            $table->string('problem', 500)->nullable(); // why it paused by itself, in plain words
            $table->unsignedInteger('lock_version')->default(1);
            $table->uuid('created_by');
            $table->uuid('updated_by')->nullable();
            $table->timestamps();
            $table->index(['group_id', 'company_id', 'status']);
        });
        Rls::enable('billing_recurring_invoices', companyScoped: true);

        // One row per schedule and date: the unique key means a date is only ever made once.
        Schema::create('billing_recurring_runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->foreignUuid('recurring_id')->constrained('billing_recurring_invoices')->cascadeOnDelete();
            $table->date('period_on');
            $table->uuid('invoice_id')->nullable();
            $table->string('outcome', 12); // issued, draft, failed
            $table->string('note', 500)->nullable();
            $table->timestampTz('created_at')->nullable();
            $table->unique(['recurring_id', 'period_on']);
        });
        Rls::enable('billing_recurring_runs', companyScoped: true);

        // Scheduler bookkeeping only (ids and a date, no RLS), like billing_statement_due.
        Schema::create('billing_recurring_due', function (Blueprint $table): void {
            $table->uuid('recurring_id')->primary();
            $table->uuid('group_id');
            $table->date('next_on');
            $table->index('next_on');
        });

        Schema::table('billing_invoices', function (Blueprint $table): void {
            $table->uuid('recurring_id')->nullable();
            $table->boolean('is_deposit')->default(false);
            $table->index(['group_id', 'quote_id']);
        });

        Schema::table('billing_invoice_lines', function (Blueprint $table): void {
            // "Less deposit paid (INV-…)" lines: the deposit invoice they take off.
            $table->uuid('deposit_invoice_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('billing_invoice_lines', fn (Blueprint $table) => $table->dropColumn('deposit_invoice_id'));
        Schema::table('billing_invoices', function (Blueprint $table): void {
            $table->dropIndex(['group_id', 'quote_id']);
            $table->dropColumn(['recurring_id', 'is_deposit']);
        });
        Schema::dropIfExists('billing_recurring_due');
        foreach (['billing_recurring_runs', 'billing_recurring_invoices'] as $t) {
            Rls::disable($t);
            Schema::dropIfExists($t);
        }
    }
};
