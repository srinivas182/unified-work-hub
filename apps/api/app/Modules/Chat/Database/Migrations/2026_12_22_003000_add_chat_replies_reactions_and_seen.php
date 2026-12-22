<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 20E: chat that feels like WhatsApp. Replies, reactions, and "seen"
 * ticks. Members of a chat may now see how far the others have read in that
 * chat (not anywhere else); each person still writes only their own row.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chat_messages', function (Blueprint $table): void {
            $table->uuid('reply_to_id')->nullable();
        });

        Schema::create('chat_reactions', function (Blueprint $table): void {
            $table->uuid('group_id');
            $table->foreignUuid('message_id')->constrained('chat_messages')->cascadeOnDelete();
            $table->uuid('user_id');
            $table->string('emoji', 16);
            $table->timestamp('created_at')->useCurrent();
            $table->primary(['message_id', 'user_id', 'emoji']);
        });
        Rls::enable('chat_reactions');
        DB::statement(<<<'SQL'
            CREATE POLICY members_only ON chat_reactions AS RESTRICTIVE
              USING (EXISTS (SELECT 1 FROM chat_messages m WHERE m.id = chat_reactions.message_id))
              WITH CHECK (EXISTS (SELECT 1 FROM chat_messages m WHERE m.id = chat_reactions.message_id)
                AND user_id = NULLIF(current_setting('app.user_id', true), '')::uuid)
            SQL);
        DB::statement(<<<'SQL'
            CREATE POLICY own_changes ON chat_reactions AS RESTRICTIVE FOR DELETE
              USING (user_id = NULLIF(current_setting('app.user_id', true), '')::uuid)
            SQL);

        // Seen ticks: read rows are visible to the chat's members; writing stays own-only.
        DB::statement('DROP POLICY IF EXISTS own_only ON chat_reads');
        DB::statement(<<<'SQL'
            CREATE POLICY members_see ON chat_reads AS RESTRICTIVE FOR SELECT
              USING (EXISTS (SELECT 1 FROM chat_rooms r WHERE r.id = chat_reads.room_id))
            SQL);
        foreach (['INSERT', 'UPDATE', 'DELETE'] as $command) {
            $using = $command === 'INSERT' ? '' : "USING (user_id = NULLIF(current_setting('app.user_id', true), '')::uuid)";
            $check = $command === 'DELETE' ? '' : "WITH CHECK (user_id = NULLIF(current_setting('app.user_id', true), '')::uuid)";
            DB::statement('CREATE POLICY own_'.strtolower($command)." ON chat_reads AS RESTRICTIVE FOR {$command} {$using} {$check}");
        }
    }

    public function down(): void
    {
        foreach (['members_see', 'own_insert', 'own_update', 'own_delete'] as $policy) {
            DB::statement("DROP POLICY IF EXISTS {$policy} ON chat_reads");
        }
        DB::statement(<<<'SQL'
            CREATE POLICY own_only ON chat_reads AS RESTRICTIVE
              USING (user_id = NULLIF(current_setting('app.user_id', true), '')::uuid)
              WITH CHECK (user_id = NULLIF(current_setting('app.user_id', true), '')::uuid)
            SQL);
        Schema::dropIfExists('chat_reactions');
        Schema::table('chat_messages', function (Blueprint $table): void {
            $table->dropColumn('reply_to_id');
        });
    }
};
