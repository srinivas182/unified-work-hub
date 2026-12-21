<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 4 (ADR-0018). Expand-only: new nullable columns and defaults, so the
 * previous release keeps working while this one rolls out.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->string('brand_color', 7)->nullable();
            $table->string('logo_path', 255)->nullable();
            $table->jsonb('wording')->default(DB::raw("'{}'::jsonb"));
            $table->timestamp('archived_at')->nullable();
        });

        Schema::table('domains', function (Blueprint $table): void {
            // pending -> active (or failed). Platform addresses are active straight away.
            $table->string('status', 20)->default('active');
            $table->string('provider_id', 64)->nullable(); // Cloudflare custom hostname id
            $table->jsonb('dns_records')->nullable(); // what the customer must add
            $table->string('failure_reason', 255)->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->index(['company_id', 'is_primary']);
        });
    }

    public function down(): void
    {
        Schema::table('domains', function (Blueprint $table): void {
            $table->dropIndex(['company_id', 'is_primary']);
            $table->dropColumn(['status', 'provider_id', 'dns_records', 'failure_reason', 'last_checked_at']);
        });
        Schema::table('companies', function (Blueprint $table): void {
            $table->dropColumn(['brand_color', 'logo_path', 'wording', 'archived_at']);
        });
    }
};
