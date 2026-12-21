<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Unified inbox: email (Sprint 8, ADR-0023). Mailboxes and conversations
 * belong to a company, or to the whole group (company_id null).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inbox_mailboxes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id')->nullable(); // null = the group's inbox
            $table->string('name', 80);
            $table->string('kind', 12); // forwarding, microsoft, google
            $table->string('address', 254); // the mailbox's own address, or the forwarding address
            $table->string('public_address', 254)->nullable(); // forwarding: the address customers write to (replies go back there)
            $table->string('status', 20)->default('active'); // active, needs_reconnect, paused
            $table->text('credentials')->nullable(); // encrypted JSON: tokens, expiry, account
            $table->text('sync_cursor')->nullable(); // provider delta link / history id
            $table->timestamp('last_synced_at')->nullable();
            $table->string('last_error', 300)->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamps();
            $table->index(['group_id', 'company_id']);
        });
        Rls::enable('inbox_mailboxes', companyScoped: true, groupWideRows: true);

        // Routing for calls that arrive without a workspace (inbound mail and
        // provider notifications). No personal data: a key, a group and a secret hash.
        Schema::create('inbox_routes', function (Blueprint $table): void {
            $table->string('key', 120)->primary(); // "fwd:<token>" or "graph:<subscription id>"
            $table->uuid('group_id');
            $table->uuid('company_id')->nullable();
            $table->uuid('mailbox_id');
            $table->string('secret_hash', 64)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->index('mailbox_id');
        });

        Schema::create('inbox_conversations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id')->nullable();
            $table->foreignUuid('mailbox_id')->constrained('inbox_mailboxes')->cascadeOnDelete();
            $table->string('subject', 300);
            $table->string('status', 12)->default('open'); // open, waiting, closed
            $table->uuid('assignee_id')->nullable();
            $table->string('thread_key', 300)->nullable(); // provider thread id
            $table->string('contact_email', 254)->nullable();
            $table->string('contact_name', 120)->nullable();
            $table->uuid('job_id')->nullable();
            $table->uuid('job_company_id')->nullable(); // the job's company (a group inbox email can become any company's job)
            $table->unsignedInteger('message_count')->default(0);
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();
            $table->index(['group_id', 'company_id', 'status', 'last_message_at']);
            $table->index(['mailbox_id', 'thread_key']);
        });
        Rls::enable('inbox_conversations', companyScoped: true, groupWideRows: true);

        Schema::create('inbox_messages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id')->nullable();
            $table->foreignUuid('conversation_id')->constrained('inbox_conversations')->cascadeOnDelete();
            $table->uuid('mailbox_id');
            $table->string('direction', 3); // in, out
            $table->string('message_id', 300)->nullable(); // RFC 5322 Message-ID
            $table->string('in_reply_to', 300)->nullable();
            $table->text('references')->nullable();
            $table->string('external_id', 300)->nullable(); // provider's own id (for replies)
            $table->string('from_email', 254);
            $table->string('from_name', 120)->nullable();
            $table->jsonb('to')->default('[]');
            $table->jsonb('cc')->default('[]');
            $table->string('subject', 300);
            $table->text('text_body')->nullable();
            $table->text('html_body')->nullable(); // already cleaned
            $table->string('snippet', 300)->nullable();
            $table->uuid('sent_by')->nullable();
            $table->string('delivery', 10)->default('received'); // received, queued, sent, failed
            $table->timestamp('sent_at');
            $table->timestamps();
            $table->index(['conversation_id', 'sent_at']);
        });
        DB::statement('CREATE UNIQUE INDEX inbox_messages_dedupe ON inbox_messages (mailbox_id, message_id) WHERE message_id IS NOT NULL');
        DB::statement('CREATE INDEX inbox_messages_lookup ON inbox_messages (mailbox_id, message_id)');
        Rls::enable('inbox_messages', companyScoped: true, groupWideRows: true);

        Schema::create('inbox_attachments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id')->nullable();
            $table->foreignUuid('message_id')->constrained('inbox_messages')->cascadeOnDelete();
            $table->string('name', 200);
            $table->string('mime', 120);
            $table->unsignedBigInteger('size');
            $table->string('path', 400);
            $table->timestamps();
        });
        Rls::enable('inbox_attachments', companyScoped: true, groupWideRows: true);
    }

    public function down(): void
    {
        foreach (['inbox_attachments', 'inbox_messages', 'inbox_conversations', 'inbox_routes', 'inbox_mailboxes'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
