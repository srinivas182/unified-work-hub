<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * WhatsApp in the shared inbox (Sprint 9, ADR-0024). Expand only: new
 * nullable columns, and from_email becomes optional (WhatsApp has phones).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inbox_mailboxes', function (Blueprint $table): void {
            $table->string('external_id', 64)->nullable(); // WhatsApp phone number id
            $table->string('account_id', 64)->nullable(); // WhatsApp Business Account id
            $table->jsonb('settings')->default('{}'); // e.g. the template for job updates
            $table->index('external_id');
        });

        Schema::table('inbox_conversations', function (Blueprint $table): void {
            $table->string('channel', 12)->default('email');
            $table->string('contact_phone', 32)->nullable();
            // WhatsApp: free-form replies only until 24 hours after the customer's last message.
            $table->timestamp('window_closes_at')->nullable();
        });

        Schema::table('inbox_messages', function (Blueprint $table): void {
            $table->string('from_email', 254)->nullable()->change();
            $table->string('from_phone', 32)->nullable();
            $table->string('kind', 16)->default('email'); // email, text, image, document, audio, video, location, template, unsupported
            $table->index(['mailbox_id', 'external_id']);
        });
    }

    public function down(): void
    {
        Schema::table('inbox_messages', function (Blueprint $table): void {
            $table->dropIndex(['mailbox_id', 'external_id']);
            $table->dropColumn(['from_phone', 'kind']);
        });
        Schema::table('inbox_conversations', function (Blueprint $table): void {
            $table->dropColumn(['channel', 'contact_phone', 'window_closes_at']);
        });
        Schema::table('inbox_mailboxes', function (Blueprint $table): void {
            $table->dropIndex(['external_id']);
            $table->dropColumn(['external_id', 'account_id', 'settings']);
        });
    }
};
