<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 47A-1 (ADR-0133): cells created on demand. An enterprise cell serves
 * one group; it is built by the provisioning pipeline, which reports each step
 * back with a short-lived ticket and collects the cell's signing key once.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cp_cells', function (Blueprint $table): void {
            $table->string('kind', 12)->default('shared'); // shared, enterprise
            $table->uuid('dedicated_group_id')->nullable();
            $table->string('size', 10)->nullable(); // small, medium, large
            $table->jsonb('steps')->default('[]');
            $table->string('provision_ticket_hash', 64)->nullable();
            $table->timestampTz('provision_ticket_expires_at')->nullable();
            $table->timestampTz('secret_collected_at')->nullable();
            $table->timestampTz('ready_at')->nullable();
            $table->timestampTz('failed_at')->nullable();
            $table->string('requested_by', 120)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('cp_cells', function (Blueprint $table): void {
            $table->dropColumn(['kind', 'dedicated_group_id', 'size', 'steps', 'provision_ticket_hash', 'provision_ticket_expires_at', 'secret_collected_at', 'ready_at', 'failed_at', 'requested_by']);
        });
    }
};
