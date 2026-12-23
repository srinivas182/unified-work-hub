<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 23B (ADR-0051): suppliers shared by every company in the group,
 * their documents (B-BBEE certificate, tax clearance), and a free supplier
 * portal reached by a private link: see orders, accept or decline them,
 * talk about an order, send documents.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchasing_suppliers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->string('name', 160);
            $table->string('email', 254)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('contact_name', 120)->nullable();
            $table->string('vat_number', 10)->nullable();
            $table->string('registration_number', 30)->nullable();
            $table->text('address')->nullable();
            $table->unsignedTinyInteger('bbbee_level')->nullable(); // 1–8; 0 means non-compliant
            $table->text('notes')->nullable();
            $table->jsonb('company_ids')->default('[]'); // companies in the group that buy from them
            $table->boolean('archived')->default(false);
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->timestamps();
            $table->index(['group_id', 'archived', 'name']);
            $table->index(['group_id', 'vat_number']);
            $table->index(['group_id', 'email']);
        });
        Rls::enable('purchasing_suppliers');

        Schema::create('purchasing_supplier_documents', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->foreignUuid('supplier_id')->constrained('purchasing_suppliers')->cascadeOnDelete();
            $table->string('kind', 20); // bbbee, tax_clearance, company_registration, other
            $table->string('name', 200);
            $table->string('mime', 100);
            $table->unsignedInteger('size');
            $table->string('path', 400);
            $table->date('expires_on')->nullable();
            $table->string('from', 10); // staff, supplier
            $table->uuid('uploaded_by')->nullable();
            $table->timestampTz('created_at');
            $table->index(['group_id', 'supplier_id']);
        });
        Rls::enable('purchasing_supplier_documents');

        Schema::create('purchasing_supplier_links', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->foreignUuid('supplier_id')->constrained('purchasing_suppliers')->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->string('sent_to', 254)->nullable();
            $table->timestampTz('expires_at');
            $table->timestampTz('last_used_at')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestampTz('created_at');
            $table->index(['group_id', 'supplier_id']);
        });
        Rls::enable('purchasing_supplier_links');

        Schema::create('purchasing_order_messages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->foreignUuid('order_id')->constrained('purchasing_orders')->cascadeOnDelete();
            $table->string('from', 10); // staff, supplier
            $table->string('author_name', 120);
            $table->uuid('user_id')->nullable();
            $table->text('body');
            $table->timestampTz('created_at');
            $table->index(['group_id', 'order_id', 'created_at']);
        });
        Rls::enable('purchasing_order_messages', companyScoped: true);

        Schema::table('purchasing_orders', function (Blueprint $table): void {
            $table->uuid('supplier_id')->nullable();
            $table->string('supplier_answer', 10)->nullable(); // accepted, declined
            $table->timestampTz('supplier_answered_at')->nullable();
            $table->date('supplier_promised_on')->nullable();
            $table->string('supplier_note', 500)->nullable();
            $table->index(['group_id', 'supplier_id']);
        });
        Schema::table('purchasing_requests', function (Blueprint $table): void {
            $table->uuid('supplier_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('purchasing_requests', fn (Blueprint $table) => $table->dropColumn('supplier_id'));
        Schema::table('purchasing_orders', function (Blueprint $table): void {
            $table->dropIndex(['group_id', 'supplier_id']);
            $table->dropColumn(['supplier_id', 'supplier_answer', 'supplier_answered_at', 'supplier_promised_on', 'supplier_note']);
        });
        foreach (['purchasing_order_messages', 'purchasing_supplier_links', 'purchasing_supplier_documents', 'purchasing_suppliers'] as $t) {
            Rls::disable($t);
            Schema::dropIfExists($t);
        }
    }
};
