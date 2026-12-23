<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 23C (ADR-0052): the supplier invoice inbox. Each company (and the
 * group) has an address suppliers send invoices to; the AI reads each one,
 * it's routed to the right company, a person checks and confirms it, and
 * questions go back and forth with the supplier on the invoice.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Read before the workspace is known (like inbox routes): no personal data, outside row-level security.
        Schema::create('purchasing_invoice_addresses', function (Blueprint $table): void {
            $table->string('token', 12)->primary();
            $table->uuid('group_id');
            $table->uuid('company_id')->nullable(); // null: the group's address
            $table->timestampTz('created_at');
            $table->unique(['group_id', 'company_id']);
        });

        Schema::create('purchasing_supplier_invoices', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id')->nullable(); // null until routed to a company
            $table->string('reference', 12);
            $table->string('status', 12)->default('reading'); // reading, to_check, confirmed, rejected
            $table->string('source', 10); // email, portal, upload
            $table->string('from_email', 254)->nullable();
            $table->string('from_name', 160)->nullable();
            $table->string('subject', 300)->nullable();
            $table->uuid('supplier_id')->nullable();
            $table->uuid('order_id')->nullable();
            $table->string('supplier_name', 160)->nullable();
            $table->string('supplier_vat_number', 10)->nullable();
            $table->string('invoice_number', 60)->nullable();
            $table->date('invoice_date')->nullable();
            $table->date('due_date')->nullable();
            $table->string('order_number_seen', 60)->nullable();
            $table->boolean('vat_charged')->default(true);
            $table->bigInteger('subtotal_minor')->default(0);
            $table->bigInteger('vat_minor')->default(0);
            $table->bigInteger('total_minor')->default(0);
            $table->string('routed_by', 12)->nullable(); // order, vat_number, address, supplier, person
            $table->jsonb('read')->default('{}'); // what the AI read, as it read it
            $table->string('file_path', 400);
            $table->string('file_name', 200);
            $table->string('file_mime', 100);
            $table->unsignedInteger('file_size');
            $table->string('message_id', 300)->nullable();
            $table->uuid('confirmed_by')->nullable();
            $table->timestampTz('confirmed_at')->nullable();
            $table->string('rejected_reason', 500)->nullable();
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestamps();
            $table->unique(['group_id', 'reference']);
            $table->index(['group_id', 'company_id', 'status']);
            $table->index(['group_id', 'supplier_id', 'invoice_number']);
            $table->index(['group_id', 'message_id']);
        });
        Rls::enable('purchasing_supplier_invoices', companyScoped: true, groupWideRows: true);

        Schema::create('purchasing_invoice_messages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id')->nullable();
            $table->foreignUuid('invoice_id')->constrained('purchasing_supplier_invoices')->cascadeOnDelete();
            $table->string('from', 10); // staff, supplier
            $table->string('author_name', 160);
            $table->uuid('user_id')->nullable();
            $table->text('body');
            $table->string('message_id', 300)->nullable();
            $table->timestampTz('created_at');
            $table->index(['group_id', 'invoice_id', 'created_at']);
            $table->index(['group_id', 'message_id']);
        });
        Rls::enable('purchasing_invoice_messages', companyScoped: true, groupWideRows: true);
    }

    public function down(): void
    {
        foreach (['purchasing_invoice_messages', 'purchasing_supplier_invoices'] as $t) {
            Rls::disable($t);
            Schema::dropIfExists($t);
        }
        Schema::dropIfExists('purchasing_invoice_addresses');
    }
};
