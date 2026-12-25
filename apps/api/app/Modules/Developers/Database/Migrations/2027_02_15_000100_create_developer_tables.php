<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 45B (ADR-0128): the public API. API keys belong to one company and
 * are stored only as a SHA-256 hash; webhooks keep an encrypted signing
 * secret (and the old one for 24 hours after a change); deliveries keep the
 * event id, type and a thin payload (ids only) for 30 days. Each key's
 * requests (route, answer, time; never bodies) are kept 30 days too.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_keys', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->string('name', 80);
            $table->jsonb('scopes')->default('[]');
            $table->jsonb('allowed_ips')->default('[]'); // empty: any address
            $table->string('key_prefix', 20);
            $table->char('key_hash', 64)->unique();
            $table->uuid('created_by'); // the key acts with this person's permissions
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['group_id', 'company_id', 'revoked_at']);
        });
        Rls::enable('api_keys', companyScoped: true);

        // What each key asked for, kept 30 days: the route, the answer and when. No bodies.
        Schema::create('api_key_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('key_id');
            $table->string('method', 7);
            $table->string('route', 80);
            $table->unsignedSmallInteger('status');
            $table->timestamp('created_at');
            $table->index(['group_id', 'key_id', 'created_at']);
        });
        Rls::enable('api_key_requests', companyScoped: true);

        Schema::create('webhook_endpoints', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->string('url', 500);
            $table->string('description', 120)->nullable();
            $table->jsonb('events')->default('[]');
            $table->text('secret_enc');
            $table->text('old_secret_enc')->nullable();
            $table->timestamp('old_secret_until')->nullable();
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('failures')->default(0);
            $table->string('paused_reason', 200)->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamps();
            $table->index(['group_id', 'company_id', 'active']);
        });
        Rls::enable('webhook_endpoints', companyScoped: true);

        Schema::create('webhook_event_deliveries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('endpoint_id');
            $table->string('event', 40);
            $table->jsonb('payload');
            $table->string('status', 10)->default('pending'); // pending, delivered, failed
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->unsignedSmallInteger('last_code')->nullable();
            $table->string('last_error', 200)->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();
            $table->index(['group_id', 'endpoint_id', 'created_at']);
        });
        Rls::enable('webhook_event_deliveries', companyScoped: true);
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_event_deliveries');
        Schema::dropIfExists('webhook_endpoints');
        Schema::dropIfExists('api_key_requests');
        Schema::dropIfExists('api_keys');
    }
};
