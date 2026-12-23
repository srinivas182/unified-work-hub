<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 23A (ADR-0050): buying things. Someone asks to buy (with photos),
 * the request is approved, it becomes a purchase order to the supplier, and
 * what arrives is recorded against the order.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchasing_settings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->string('request_prefix', 10)->default('PR-');
            $table->string('order_prefix', 10)->default('PO-');
            $table->string('receipt_prefix', 10)->default('GRN-');
            $table->text('deliver_to')->nullable();
            $table->text('order_terms')->nullable();
            $table->bigInteger('approve_below_minor')->nullable(); // requests under this total are approved straight away
            $table->uuid('updated_by')->nullable();
            $table->timestamps();
            $table->unique(['group_id', 'company_id']);
        });
        Rls::enable('purchasing_settings', companyScoped: true);

        Schema::create('purchasing_sequences', function (Blueprint $table): void {
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->string('kind', 20);
            $table->unsignedInteger('last_number')->default(0);
            $table->primary(['group_id', 'company_id', 'kind']);
        });
        Rls::enable('purchasing_sequences', companyScoped: true);

        Schema::create('purchasing_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->string('number', 30);
            $table->string('status', 20)->default('draft'); // draft, awaiting_approval, approved, declined, ordered, cancelled
            $table->string('title', 160);
            $table->text('reason')->nullable();
            $table->date('needed_by')->nullable();
            $table->string('supplier_name', 160)->nullable();
            $table->string('supplier_email', 254)->nullable();
            $table->string('supplier_phone', 30)->nullable();
            $table->uuid('job_id')->nullable();
            $table->boolean('prices_include_vat')->default(true);
            $table->boolean('vat_registered')->default(false);
            $table->bigInteger('subtotal_minor')->default(0);
            $table->bigInteger('vat_minor')->default(0);
            $table->bigInteger('total_minor')->default(0);
            $table->uuid('approval_request_id')->nullable();
            $table->timestampTz('decided_at')->nullable();
            $table->uuid('order_id')->nullable();
            $table->uuid('requested_by');
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestamps();
            $table->unique(['group_id', 'company_id', 'number']);
            $table->index(['group_id', 'company_id', 'status']);
            $table->index(['group_id', 'requested_by']);
            $table->index(['group_id', 'job_id']);
        });
        Rls::enable('purchasing_requests', companyScoped: true);

        Schema::create('purchasing_orders', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->string('number', 30);
            $table->string('status', 20)->default('draft'); // draft, sent, part_received, received, closed, cancelled
            $table->uuid('request_id')->nullable();
            $table->jsonb('supplier')->default('{}');
            $table->uuid('job_id')->nullable();
            $table->string('title', 160)->nullable();
            $table->text('deliver_to')->nullable();
            $table->date('expected_on')->nullable();
            $table->text('notes')->nullable();
            $table->text('terms')->nullable();
            $table->boolean('prices_include_vat')->default(false);
            $table->boolean('vat_registered')->default(false);
            $table->char('currency', 3)->default('ZAR');
            $table->bigInteger('subtotal_minor')->default(0);
            $table->bigInteger('vat_minor')->default(0);
            $table->bigInteger('total_minor')->default(0);
            $table->bigInteger('received_minor')->default(0);
            $table->timestampTz('sent_at')->nullable();
            $table->string('sent_via', 10)->nullable();
            $table->string('closed_reason', 300)->nullable();
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestamps();
            $table->unique(['group_id', 'company_id', 'number']);
            $table->index(['group_id', 'company_id', 'status']);
            $table->index(['group_id', 'request_id']);
            $table->index(['group_id', 'job_id']);
        });
        Rls::enable('purchasing_orders', companyScoped: true);

        foreach (['purchasing_request_lines' => ['request_id', 'purchasing_requests'], 'purchasing_order_lines' => ['order_id', 'purchasing_orders']] as $name => [$key, $parent]) {
            Schema::create($name, function (Blueprint $table) use ($key, $parent, $name): void {
                $table->uuid('id')->primary();
                $table->uuid('group_id');
                $table->uuid('company_id');
                $table->foreignUuid($key)->constrained($parent)->cascadeOnDelete();
                $table->unsignedSmallInteger('position');
                $table->string('description', 500);
                $table->bigInteger('quantity_milli')->default(1000);
                $table->string('unit', 20)->nullable();
                $table->bigInteger('unit_price_minor')->default(0);
                $table->string('vat_code', 10)->default('standard');
                $table->unsignedSmallInteger('vat_rate_bp')->default(0);
                $table->bigInteger('net_minor')->default(0);
                $table->bigInteger('vat_minor')->default(0);
                $table->bigInteger('total_minor')->default(0);
                if ($name === 'purchasing_order_lines') {
                    $table->bigInteger('received_milli')->default(0);
                }
                $table->index(['group_id', $key]);
            });
            Rls::enable($name, companyScoped: true);
        }

        Schema::create('purchasing_receipts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->foreignUuid('order_id')->constrained('purchasing_orders')->cascadeOnDelete();
            $table->string('number', 30);
            $table->date('received_on');
            $table->text('note')->nullable();
            $table->bigInteger('value_minor')->default(0);
            $table->uuid('received_by');
            $table->timestampTz('created_at');
            $table->unique(['group_id', 'company_id', 'number']);
            $table->index(['group_id', 'order_id']);
        });
        Rls::enable('purchasing_receipts', companyScoped: true);

        Schema::create('purchasing_receipt_lines', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->foreignUuid('receipt_id')->constrained('purchasing_receipts')->cascadeOnDelete();
            $table->uuid('order_line_id');
            $table->bigInteger('quantity_milli');
            $table->string('problem', 300)->nullable();
            $table->index(['group_id', 'receipt_id']);
        });
        Rls::enable('purchasing_receipt_lines', companyScoped: true);

        Schema::create('purchasing_photos', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->string('owner_type', 12); // request, receipt
            $table->uuid('owner_id')->nullable(); // empty until the request is saved
            $table->string('name', 200);
            $table->string('mime', 100);
            $table->unsignedInteger('size');
            $table->string('path', 400);
            $table->uuid('uploaded_by');
            $table->timestampTz('created_at');
            $table->index(['group_id', 'owner_type', 'owner_id']);
        });
        Rls::enable('purchasing_photos', companyScoped: true);

        Schema::create('purchasing_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->string('subject_type', 10); // request, order
            $table->uuid('subject_id');
            $table->string('kind', 30);
            $table->jsonb('detail')->default('{}');
            $table->uuid('user_id')->nullable();
            $table->timestampTz('at');
            $table->index(['group_id', 'subject_type', 'subject_id', 'at']);
        });
        Rls::enable('purchasing_events', companyScoped: true);
    }

    public function down(): void
    {
        foreach (['purchasing_events', 'purchasing_photos', 'purchasing_receipt_lines', 'purchasing_receipts', 'purchasing_order_lines', 'purchasing_orders',
            'purchasing_request_lines', 'purchasing_requests', 'purchasing_sequences', 'purchasing_settings'] as $t) {
            Rls::disable($t);
            Schema::dropIfExists($t);
        }
    }
};
