<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint R3 (ADR-0169): paying suppliers. Confirmed supplier invoices get a
 * payment state (ready to pay, waiting for approval, in a bank batch, paid),
 * bank batches that make a bulk payment file for the bank, and the payments
 * themselves. The hub never moves money: people upload the file to their bank.
 *
 * Additive only: new nullable columns and new tables.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchasing_supplier_invoices', function (Blueprint $table): void {
            $table->string('pay_status', 12)->nullable(); // null (not started), waiting, ready, in_batch, paid
            $table->bigInteger('paid_minor')->default(0);
            $table->date('paid_on')->nullable();
            $table->uuid('pay_approval_id')->nullable();
            $table->uuid('ready_by')->nullable();
            $table->timestampTz('ready_at')->nullable();
            $table->string('pay_note', 300)->nullable(); // e.g. why an approver turned the payment down
            $table->index(['group_id', 'company_id', 'pay_status']);
        });

        Schema::create('purchasing_payment_batches', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->string('number', 12);
            $table->string('status', 10)->default('open'); // open, sent, paid, cancelled
            $table->unsignedInteger('item_count')->default(0);
            $table->bigInteger('total_minor')->default(0);
            $table->char('currency', 3)->default('ZAR');
            $table->uuid('created_by');
            $table->unsignedInteger('downloads')->default(0);
            $table->uuid('sent_by')->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->uuid('paid_by')->nullable();
            $table->date('paid_on')->nullable();
            $table->string('bank_reference', 60)->nullable();
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestamps();
            $table->unique(['group_id', 'company_id', 'number']);
            $table->index(['group_id', 'company_id', 'status']);
        });
        Rls::enable('purchasing_payment_batches', companyScoped: true);

        Schema::create('purchasing_payment_batch_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->foreignUuid('batch_id')->constrained('purchasing_payment_batches')->cascadeOnDelete();
            $table->foreignUuid('invoice_id')->constrained('purchasing_supplier_invoices');
            $table->uuid('supplier_id');
            $table->uuid('bank_account_id'); // the checked account the file pays
            $table->bigInteger('amount_minor');
            $table->boolean('holds')->default(true); // true while the invoice is held by this batch
            $table->string('outcome', 10)->nullable(); // paid, left_out, removed, undone
            $table->timestampTz('created_at');
            $table->index(['group_id', 'batch_id']);
        });
        Rls::enable('purchasing_payment_batch_items', companyScoped: true);
        // An invoice can be in only one batch at a time.
        DB::statement('CREATE UNIQUE INDEX purchasing_batch_items_one_open ON purchasing_payment_batch_items (invoice_id) WHERE holds');

        Schema::create('purchasing_supplier_payments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->foreignUuid('invoice_id')->constrained('purchasing_supplier_invoices');
            $table->uuid('supplier_id')->nullable();
            $table->uuid('batch_id')->nullable();
            $table->bigInteger('amount_minor');
            $table->char('currency', 3)->default('ZAR');
            $table->date('paid_on');
            $table->string('reference', 60)->nullable();
            $table->string('source', 8); // hand, batch, bank
            $table->uuid('bank_line_id')->nullable();
            $table->uuid('recorded_by')->nullable();
            $table->timestampTz('removed_at')->nullable();
            $table->uuid('removed_by')->nullable();
            $table->timestampTz('created_at');
            $table->index(['group_id', 'company_id', 'invoice_id']);
            $table->index(['group_id', 'company_id', 'paid_on']);
        });
        Rls::enable('purchasing_supplier_payments', companyScoped: true);
        // One bank line pays once; one batch pays an invoice once.
        DB::statement('CREATE UNIQUE INDEX purchasing_payments_bank_line ON purchasing_supplier_payments (bank_line_id) WHERE removed_at IS NULL AND bank_line_id IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX purchasing_payments_batch_invoice ON purchasing_supplier_payments (batch_id, invoice_id) WHERE removed_at IS NULL AND batch_id IS NOT NULL');
    }

    public function down(): void
    {
        foreach (['purchasing_supplier_payments', 'purchasing_payment_batch_items', 'purchasing_payment_batches'] as $t) {
            Rls::disable($t);
            Schema::dropIfExists($t);
        }
        Schema::table('purchasing_supplier_invoices', function (Blueprint $table): void {
            $table->dropIndex(['group_id', 'company_id', 'pay_status']);
            $table->dropColumn(['pay_status', 'paid_minor', 'paid_on', 'pay_approval_id', 'ready_by', 'ready_at', 'pay_note']);
        });
    }
};
