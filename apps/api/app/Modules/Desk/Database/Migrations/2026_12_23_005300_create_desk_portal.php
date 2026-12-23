<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 25B (ADR-0059): clients follow their tickets. A public "get help"
 * form, a private link per requester to see and answer their tickets, the
 * conversation on each ticket, and the client's rating when it's fixed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('desk_messages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('ticket_id');
            $table->string('from', 8); // staff, client
            $table->string('author_name', 120);
            $table->uuid('user_id')->nullable();
            $table->text('body');
            $table->string('sent_via', 12)->nullable(); // email, whatsapp, portal
            $table->timestamp('created_at');
            $table->index(['group_id', 'ticket_id', 'created_at']);
        });
        Rls::enable('desk_messages', companyScoped: true);

        // Read before anyone signs in (like supplier links): holds a hash and the requester's address only.
        Schema::create('desk_client_links', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->char('token_hash', 64)->unique();
            $table->string('email', 200)->nullable();
            $table->string('phone', 30)->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('created_at');
        });
        Rls::enable('desk_client_links', companyScoped: true);

        Schema::table('desk_tickets', function (Blueprint $table): void {
            $table->string('rating', 5)->nullable(); // good, okay, bad
            $table->string('rating_comment', 1000)->nullable();
            $table->timestamp('rated_at')->nullable();
            $table->timestamp('rating_asked_at')->nullable();
            $table->string('conversation_source', 12)->nullable(); // inbox: replies go back through the email or WhatsApp conversation
        });
    }

    public function down(): void
    {
        Schema::table('desk_tickets', function (Blueprint $table): void {
            $table->dropColumn(['rating', 'rating_comment', 'rated_at', 'rating_asked_at', 'conversation_source']);
        });
        Schema::dropIfExists('desk_client_links');
        Schema::dropIfExists('desk_messages');
    }
};
