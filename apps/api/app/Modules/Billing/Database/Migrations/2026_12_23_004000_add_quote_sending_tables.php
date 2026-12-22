<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 22B (ADR-0047): approval before sending, links the client opens,
 * their answer, optional lines, and what happened to each quote.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('billing_settings', function (Blueprint $table): void {
            $table->bigInteger('quote_approval_from_minor')->nullable(); // null: no approval needed
        });

        Schema::table('billing_quotes', function (Blueprint $table): void {
            $table->string('status', 20)->default('draft')->change(); // room for awaiting_approval
            $table->uuid('approval_request_id')->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->string('sent_via', 10)->nullable();
            $table->timestampTz('viewed_at')->nullable();
            $table->timestampTz('answered_at')->nullable();
            $table->string('answered_by', 120)->nullable();
            $table->string('answered_via', 10)->nullable(); // online, whatsapp
            $table->string('answered_ip', 45)->nullable();
            $table->text('signature')->nullable(); // a drawing (PNG data URL), if they added one
            $table->string('decline_reason', 500)->nullable();
        });

        Schema::table('billing_quote_lines', function (Blueprint $table): void {
            $table->boolean('optional')->default(false);
            $table->boolean('selected')->default(true);
        });

        Schema::create('billing_quote_links', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->foreignUuid('quote_id')->constrained('billing_quotes')->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->string('channel', 10); // email, whatsapp, link
            $table->string('recipient', 160)->nullable();
            $table->uuid('created_by')->nullable();
            $table->unsignedInteger('views')->default(0);
            $table->timestampTz('last_viewed_at')->nullable();
            $table->timestampTz('created_at')->nullable();
            $table->index(['quote_id']);
        });
        Rls::enable('billing_quote_links', companyScoped: true);

        Schema::create('billing_quote_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->foreignUuid('quote_id')->constrained('billing_quotes')->cascadeOnDelete();
            $table->string('kind', 24);
            $table->jsonb('detail')->default('{}');
            $table->uuid('user_id')->nullable();
            $table->string('client_name', 160)->nullable();
            $table->timestampTz('at');
            $table->index(['quote_id', 'at']);
        });
        Rls::enable('billing_quote_events', companyScoped: true);
    }

    public function down(): void
    {
        foreach (['billing_quote_events', 'billing_quote_links'] as $t) {
            Rls::disable($t);
            Schema::dropIfExists($t);
        }
        Schema::table('billing_quote_lines', fn (Blueprint $table) => $table->dropColumn(['optional', 'selected']));
        Schema::table('billing_quotes', fn (Blueprint $table) => $table->dropColumn(['approval_request_id', 'sent_at', 'sent_via', 'viewed_at', 'answered_at', 'answered_by', 'answered_via', 'answered_ip', 'signature', 'decline_reason']));
        Schema::table('billing_settings', fn (Blueprint $table) => $table->dropColumn('quote_approval_from_minor'));
    }
};
