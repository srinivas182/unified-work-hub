<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 22A (ADR-0046): quotes, saved items, each company's document details
 * and numbering. Money is in minor units with its currency; quantities are in
 * thousandths; VAT rates in basis points (1500 = 15%). Every table is per
 * company under row-level security.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billing_settings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->string('legal_name', 160)->nullable();
            $table->string('registration_number', 40)->nullable();
            $table->boolean('vat_registered')->nullable(); // null: not answered yet
            $table->string('vat_number', 10)->nullable();
            $table->text('address')->nullable();
            $table->string('email', 160)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('quote_prefix', 10)->default('Q-');
            $table->unsignedSmallInteger('quote_valid_days')->default(30);
            $table->text('quote_terms')->nullable();
            $table->boolean('prices_include_vat')->default(false);
            $table->uuid('updated_by')->nullable();
            $table->timestamps();
            $table->unique(['group_id', 'company_id']);
        });
        Rls::enable('billing_settings', companyScoped: true);

        Schema::create('billing_sequences', function (Blueprint $table): void {
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->string('kind', 20);
            $table->unsignedInteger('last_number')->default(0);
            $table->primary(['group_id', 'company_id', 'kind']);
        });
        Rls::enable('billing_sequences', companyScoped: true);

        Schema::create('billing_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->string('name', 160);
            $table->string('unit', 20)->nullable();
            $table->bigInteger('unit_price_minor')->default(0);
            $table->string('vat_code', 10)->default('standard'); // standard, zero, exempt
            $table->boolean('archived')->default(false);
            $table->unsignedInteger('used_count')->default(0);
            $table->timestampTz('last_used_at')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamps();
            $table->index(['group_id', 'company_id', 'archived', 'name']);
        });
        Rls::enable('billing_items', companyScoped: true);

        Schema::create('billing_quotes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->string('number', 30);
            $table->string('status', 12)->default('draft');
            $table->uuid('client_id')->nullable();
            $table->uuid('deal_id')->nullable();
            $table->jsonb('bill_to')->default('{}'); // name, email, phone, address, vat_number: kept as they were on the quote
            $table->string('title', 160)->nullable();
            $table->date('issued_on');
            $table->date('valid_until')->nullable();
            $table->boolean('prices_include_vat')->default(false);
            $table->boolean('vat_registered')->default(false);
            $table->char('currency', 3)->default('ZAR');
            $table->text('notes')->nullable();
            $table->text('terms')->nullable();
            $table->bigInteger('subtotal_minor')->default(0); // before VAT
            $table->bigInteger('vat_minor')->default(0);
            $table->bigInteger('total_minor')->default(0);
            $table->unsignedInteger('lock_version')->default(1);
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->timestamps();
            $table->unique(['group_id', 'company_id', 'number']);
            $table->index(['group_id', 'company_id', 'status', 'updated_at']);
            $table->index(['group_id', 'client_id']);
            $table->index(['group_id', 'deal_id']);
        });
        Rls::enable('billing_quotes', companyScoped: true);

        Schema::create('billing_quote_lines', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->foreignUuid('quote_id')->constrained('billing_quotes')->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('kind', 8)->default('item'); // item, heading
            $table->string('description', 2000);
            $table->uuid('item_id')->nullable();
            $table->bigInteger('quantity_milli')->default(1000);
            $table->string('unit', 20)->nullable();
            $table->bigInteger('unit_price_minor')->default(0);
            $table->unsignedSmallInteger('discount_bp')->default(0);
            $table->string('vat_code', 10)->default('standard'); // standard, zero, exempt, none
            $table->unsignedSmallInteger('vat_rate_bp')->default(0);
            $table->bigInteger('net_minor')->default(0);
            $table->bigInteger('vat_minor')->default(0);
            $table->bigInteger('total_minor')->default(0);
            $table->index(['quote_id', 'position']);
        });
        Rls::enable('billing_quote_lines', companyScoped: true);

        // What each company last put in "Bill to" for a client, to fill the next quote.
        Schema::create('billing_client_details', function (Blueprint $table): void {
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('client_id');
            $table->jsonb('bill_to')->default('{}');
            $table->timestamps();
            $table->primary(['group_id', 'company_id', 'client_id']);
        });
        Rls::enable('billing_client_details', companyScoped: true);
    }

    public function down(): void
    {
        foreach (['billing_client_details', 'billing_quote_lines', 'billing_quotes', 'billing_items', 'billing_sequences', 'billing_settings'] as $table) {
            Rls::disable($table);
            Schema::dropIfExists($table);
        }
    }
};
