<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 27A (ADR-0067): documents asked of a client (FICA: ID, proof of
 * address, company registration…), sent through a private link the client
 * opens without signing in, checked by staff, and asked for again when they
 * expire. Files are on the private disk.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('client_documents', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('client_id');
            $table->uuid('company_id'); // the company asking
            $table->string('kind', 24);
            $table->string('label', 120);
            $table->string('status', 10)->default('requested'); // requested, received, accepted, rejected, expired
            $table->string('path')->nullable();
            $table->string('file_name', 200)->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->uuid('decided_by')->nullable();
            $table->string('reason', 300)->nullable();
            $table->date('expires_on')->nullable();
            $table->uuid('requested_by');
            $table->timestamps();
            $table->index(['group_id', 'client_id']);
        });
        Rls::enable('client_documents');

        Schema::create('client_document_links', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('client_id');
            $table->uuid('company_id');
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->uuid('created_by')->nullable();
            $table->unsignedInteger('views')->default(0);
            $table->timestamps();
        });
        Rls::enable('client_document_links');

        // Scheduler bookkeeping only (ids and dates, no RLS).
        Schema::create('client_document_expiry', function (Blueprint $table): void {
            $table->uuid('document_id')->primary();
            $table->uuid('group_id');
            $table->date('expires_on')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_document_expiry');
        Schema::dropIfExists('client_document_links');
        Schema::dropIfExists('client_documents');
    }
};
