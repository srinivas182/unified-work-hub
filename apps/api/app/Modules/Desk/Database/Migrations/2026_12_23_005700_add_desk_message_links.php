<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 26-0: ticket messages that came through the Inbox (so they show once),
 * and photos a client attached (stored as files on the ticket's job).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('desk_messages', function (Blueprint $table): void {
            $table->uuid('inbox_message_id')->nullable();
            $table->jsonb('attachment_ids')->nullable();
            $table->index(['ticket_id', 'inbox_message_id']);
        });
    }

    public function down(): void
    {
        Schema::table('desk_messages', function (Blueprint $table): void {
            $table->dropIndex(['ticket_id', 'inbox_message_id']);
            $table->dropColumn(['inbox_message_id', 'attachment_ids']);
        });
    }
};
