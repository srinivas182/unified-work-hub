<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 24D (ADR-0057): suppliers connect their own systems. A supplier asks
 * (or staff set it up), the company approves, the supplier gets a key for our
 * supplier API and a secret to check the signed updates we send to them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchasing_supplier_connections', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('supplier_id');
            $table->string('status', 12); // requested, active, paused, revoked
            $table->string('webhook_url', 500)->nullable();
            $table->string('contact_email', 200)->nullable();
            $table->string('requested_via', 10); // portal, staff
            $table->string('requested_by', 120)->nullable();
            $table->string('key_prefix', 20)->nullable();
            $table->char('key_hash', 64)->nullable()->unique();
            $table->text('reveal_enc')->nullable(); // key and secret, encrypted, until the supplier sees them once
            $table->text('secret_enc')->nullable();
            $table->text('old_secret_enc')->nullable();
            $table->timestamp('old_secret_until')->nullable();
            $table->uuid('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->unsignedSmallInteger('failures')->default(0);
            $table->string('paused_reason', 200)->nullable();
            $table->timestamps();
            $table->index(['group_id', 'company_id', 'status']);
            $table->index(['group_id', 'supplier_id']);
        });
        Rls::enable('purchasing_supplier_connections', companyScoped: true);

        Schema::create('purchasing_webhook_deliveries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('connection_id');
            $table->string('event', 40);
            $table->jsonb('payload');
            $table->string('status', 10)->default('pending'); // pending, delivered, failed
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->unsignedSmallInteger('last_code')->nullable();
            $table->string('last_error', 200)->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();
            $table->index(['group_id', 'connection_id', 'created_at']);
        });
        Rls::enable('purchasing_webhook_deliveries', companyScoped: true);
    }

    public function down(): void
    {
        Schema::dropIfExists('purchasing_webhook_deliveries');
        Schema::dropIfExists('purchasing_supplier_connections');
    }
};
