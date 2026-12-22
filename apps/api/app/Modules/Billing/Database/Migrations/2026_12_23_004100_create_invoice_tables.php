<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 22C (ADR-0048): invoices and credit notes. A draft has no number;
 * the number is given when it's issued, per company, so numbers have no gaps.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('billing_settings', function (Blueprint $table): void {
            $table->string('invoice_prefix', 10)->default('INV-');
            $table->string('credit_prefix', 10)->default('CN-');
            $table->unsignedSmallInteger('invoice_due_days')->default(30);
            $table->text('invoice_terms')->nullable();
            $table->text('bank_details')->nullable();
        });

        Schema::table('billing_quotes', function (Blueprint $table): void {
            $table->uuid('invoice_id')->nullable();
        });

        Schema::create('billing_invoices', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->string('kind', 12)->default('invoice'); // invoice, credit_note
            $table->string('number', 30)->nullable(); // given when issued
            $table->string('status', 12)->default('draft'); // draft, issued
            $table->uuid('credited_invoice_id')->nullable();
            $table->string('credit_reason', 500)->nullable();
            $table->uuid('client_id')->nullable();
            $table->uuid('deal_id')->nullable();
            $table->uuid('quote_id')->nullable();
            $table->jsonb('bill_to')->default('{}');
            $table->string('title', 160)->nullable();
            $table->date('issued_on');
            $table->date('due_on')->nullable();
            $table->boolean('prices_include_vat')->default(false);
            $table->boolean('vat_registered')->default(false);
            $table->char('currency', 3)->default('ZAR');
            $table->text('notes')->nullable();
            $table->text('terms')->nullable();
            $table->bigInteger('subtotal_minor')->default(0);
            $table->bigInteger('vat_minor')->default(0);
            $table->bigInteger('total_minor')->default(0);
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestampTz('issued_at')->nullable();
            $table->uuid('issued_by')->nullable();
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->timestamps();
            $table->unique(['group_id', 'company_id', 'number']);
            $table->index(['group_id', 'company_id', 'kind', 'status', 'issued_on']);
            $table->index(['group_id', 'credited_invoice_id']);
            $table->index(['group_id', 'client_id']);
        });
        Rls::enable('billing_invoices', companyScoped: true);

        Schema::create('billing_invoice_lines', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->foreignUuid('invoice_id')->constrained('billing_invoices')->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('kind', 8)->default('item');
            $table->string('description', 2000);
            $table->uuid('item_id')->nullable();
            $table->bigInteger('quantity_milli')->default(1000);
            $table->string('unit', 20)->nullable();
            $table->bigInteger('unit_price_minor')->default(0);
            $table->unsignedSmallInteger('discount_bp')->default(0);
            $table->string('vat_code', 10)->default('standard');
            $table->unsignedSmallInteger('vat_rate_bp')->default(0);
            $table->bigInteger('net_minor')->default(0);
            $table->bigInteger('vat_minor')->default(0);
            $table->bigInteger('total_minor')->default(0);
            $table->index(['invoice_id', 'position']);
        });
        Rls::enable('billing_invoice_lines', companyScoped: true);
    }

    public function down(): void
    {
        foreach (['billing_invoice_lines', 'billing_invoices'] as $t) {
            Rls::disable($t);
            Schema::dropIfExists($t);
        }
        Schema::table('billing_quotes', fn (Blueprint $table) => $table->dropColumn('invoice_id'));
        Schema::table('billing_settings', fn (Blueprint $table) => $table->dropColumn(['invoice_prefix', 'credit_prefix', 'invoice_due_days', 'invoice_terms', 'bank_details']));
    }
};
