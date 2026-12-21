<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Documents, templates and e-signature v1 (Sprint 10, ADR-0025). The signing
 * trail (doc_events) is append-only, like the audit log.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('doc_templates', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id')->nullable(); // null = every company in the group
            $table->string('name', 120);
            $table->text('body'); // Markdown with {{merge.fields}}
            $table->uuid('created_by');
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
        });
        Rls::enable('doc_templates', companyScoped: true, groupWideRows: true);

        Schema::create('doc_documents', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('job_id')->nullable();
            $table->uuid('template_id')->nullable();
            $table->string('title', 200);
            $table->string('source', 10); // template, upload
            $table->text('body')->nullable(); // rendered Markdown, frozen once sent
            $table->string('file_path', 400);
            $table->char('file_hash', 64);
            $table->string('status', 20)->default('draft'); // draft, out_for_signature, signed, declined, voided
            $table->string('signed_path', 400)->nullable();
            $table->char('signed_hash', 64)->nullable();
            $table->string('certificate_path', 400)->nullable();
            $table->char('certificate_hash', 64)->nullable();
            $table->uuid('created_by');
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['group_id', 'company_id', 'created_at']);
            $table->index('job_id');
        });
        Rls::enable('doc_documents', companyScoped: true);

        Schema::create('doc_signers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->foreignUuid('document_id')->constrained('doc_documents')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('email', 254);
            $table->char('token_hash', 64)->unique();
            $table->string('status', 12)->default('pending'); // pending, viewed, signed, declined
            $table->char('code_hash', 64)->nullable();
            $table->timestamp('code_expires_at')->nullable();
            $table->unsignedSmallInteger('code_attempts')->default(0);
            $table->string('signature_text', 120)->nullable();
            $table->string('signature_image_path', 400)->nullable();
            $table->string('decline_reason', 500)->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 300)->nullable();
            $table->timestamp('viewed_at')->nullable();
            $table->timestamp('signed_at')->nullable();
            $table->timestamp('declined_at')->nullable();
            $table->timestamp('expires_at');
            $table->timestamps();
        });
        Rls::enable('doc_signers', companyScoped: true);

        Schema::create('doc_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('document_id');
            $table->uuid('signer_id')->nullable();
            $table->uuid('actor_id')->nullable(); // a staff member, or null for the signer
            $table->string('action', 30);
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 300)->nullable();
            $table->jsonb('data')->default('{}');
            $table->timestamp('occurred_at');
            $table->index(['document_id', 'occurred_at']);
        });
        Rls::enable('doc_events', companyScoped: true);
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION doc_events_append_only() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
              RAISE EXCEPTION 'doc_events is append-only';
            END $$;
            CREATE TRIGGER doc_events_no_change BEFORE UPDATE OR DELETE ON doc_events
              FOR EACH ROW EXECUTE FUNCTION doc_events_append_only();
            SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS doc_events_no_change ON doc_events; DROP FUNCTION IF EXISTS doc_events_append_only()');
        foreach (['doc_events', 'doc_signers', 'doc_documents', 'doc_templates'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
