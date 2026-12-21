<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Team chat (Sprint 9, ADR-0024). Privacy is enforced by the database: a
 * chat and its messages are visible only to its members, whatever their
 * role (admins included). Members are kept on the room (member_ids) so the
 * policies don't refer back to their own table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_rooms', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->string('kind', 10); // direct, group
            $table->string('name', 80)->nullable();
            $table->string('direct_key', 80)->nullable(); // "{smaller id}:{larger id}" for direct chats
            $table->uuid('created_by');
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();
            $table->unique(['group_id', 'direct_key']);
        });
        DB::statement("ALTER TABLE chat_rooms ADD COLUMN member_ids uuid[] NOT NULL DEFAULT '{}'");
        DB::statement("ALTER TABLE chat_rooms ADD COLUMN muted_ids uuid[] NOT NULL DEFAULT '{}'");
        DB::statement('CREATE INDEX chat_rooms_members ON chat_rooms USING gin (member_ids)');
        Rls::enable('chat_rooms');
        DB::statement(<<<'SQL'
            CREATE POLICY members_only ON chat_rooms AS RESTRICTIVE
              USING (NULLIF(current_setting('app.user_id', true), '')::uuid = ANY (member_ids))
              WITH CHECK (NULLIF(current_setting('app.user_id', true), '')::uuid = ANY (member_ids))
            SQL);

        Schema::create('chat_messages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->foreignUuid('room_id')->constrained('chat_rooms')->cascadeOnDelete();
            $table->uuid('author_id');
            $table->text('body');
            $table->timestamp('edited_at')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
            $table->index(['room_id', 'created_at']);
        });
        Rls::enable('chat_messages');
        // The room must be visible to the person, which the rooms policy limits to members.
        DB::statement(<<<'SQL'
            CREATE POLICY members_only ON chat_messages AS RESTRICTIVE
              USING (EXISTS (SELECT 1 FROM chat_rooms r WHERE r.id = chat_messages.room_id))
              WITH CHECK (EXISTS (SELECT 1 FROM chat_rooms r WHERE r.id = chat_messages.room_id))
            SQL);

        // What each person has read. Only their own row is visible.
        Schema::create('chat_reads', function (Blueprint $table): void {
            $table->uuid('group_id');
            $table->foreignUuid('room_id')->constrained('chat_rooms')->cascadeOnDelete();
            $table->uuid('user_id');
            $table->timestamp('last_read_at')->nullable();
            $table->primary(['room_id', 'user_id']);
        });
        Rls::enable('chat_reads');
        DB::statement(<<<'SQL'
            CREATE POLICY own_only ON chat_reads AS RESTRICTIVE
              USING (user_id = NULLIF(current_setting('app.user_id', true), '')::uuid)
              WITH CHECK (user_id = NULLIF(current_setting('app.user_id', true), '')::uuid)
            SQL);

        // Leaving a chat removes you from member_ids, which the members-only
        // policy would refuse (you'd no longer pass it). chat_leave() runs as
        // the owner, removes only the caller (app.user_id) from a group chat
        // in the caller's own workspace, and deletes a chat nobody is left in.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION chat_leave(p_room uuid) RETURNS void
            LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
            DECLARE
              me uuid := NULLIF(current_setting('app.user_id', true), '')::uuid;
              grp uuid := NULLIF(current_setting('app.group_id', true), '')::uuid;
            BEGIN
              IF me IS NULL OR grp IS NULL THEN
                RETURN;
              END IF;
              UPDATE chat_rooms
                 SET member_ids = array_remove(member_ids, me), muted_ids = array_remove(muted_ids, me), updated_at = now()
               WHERE id = p_room AND group_id = grp AND kind = 'group' AND me = ANY (member_ids);
              DELETE FROM chat_rooms WHERE id = p_room AND group_id = grp AND cardinality(member_ids) = 0;
            END $$;
            REVOKE ALL ON FUNCTION chat_leave(uuid) FROM PUBLIC;
            SQL);
        DB::statement('ALTER TABLE chat_rooms NO FORCE ROW LEVEL SECURITY');
        DB::unprepared(<<<'SQL'
            DO $$
            BEGIN
              IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'uwh_app') THEN
                GRANT EXECUTE ON FUNCTION chat_leave(uuid) TO uwh_app;
              END IF;
            END $$;
            SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP FUNCTION IF EXISTS chat_leave(uuid)');
        Schema::dropIfExists('chat_reads');
        Schema::dropIfExists('chat_messages');
        Schema::dropIfExists('chat_rooms');
    }
};
