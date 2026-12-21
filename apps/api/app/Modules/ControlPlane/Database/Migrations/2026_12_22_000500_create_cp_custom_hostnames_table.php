<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Customers' own domains, as registered with Cloudflare for SaaS (ADR-0018). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cp_custom_hostnames', function (Blueprint $table): void {
            $table->string('host', 253)->primary();
            $table->foreignUuid('group_id')->constrained('cp_groups', 'group_id')->cascadeOnDelete();
            $table->string('provider_id', 64)->nullable();
            $table->string('status', 20)->default('pending');
            $table->jsonb('dns_records')->nullable();
            $table->string('failure_reason', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cp_custom_hostnames');
    }
};
