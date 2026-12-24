<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 31D (ADR-0085): people ask for a copy of their data, or for it to be
 * deleted. Copies are made at once; deletions go to the group's admins, who
 * must answer within 30 days.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('privacy_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('user_id');
            $table->string('kind', 8); // export, delete
            $table->string('status', 10); // preparing, ready, expired | waiting, done, declined
            $table->text('note')->nullable(); // the person's words
            $table->text('answer')->nullable(); // why it was declined
            $table->jsonb('kept')->nullable(); // what the law made us keep, shown to the person
            $table->uuid('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->string('path', 300)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->date('due_on')->nullable();
            $table->timestamps();
            $table->index(['group_id', 'kind', 'status']);
        });
        Rls::enable('privacy_requests');

        // A deletion only blanks the sign-in account when the person belongs to no
        // other workspace. RLS hides other groups' memberships, so this runs as the
        // owner and answers with a number only: how many memberships the caller's
        // subject has outside the current group. memberships is NO FORCE so the
        // owner's function can see them; uwh_app stays bound by the policy.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION identity_other_memberships(p_user uuid) RETURNS integer
            LANGUAGE plpgsql STABLE SECURITY DEFINER SET search_path = public AS $$
            DECLARE
              grp uuid := NULLIF(current_setting('app.group_id', true), '')::uuid;
            BEGIN
              IF grp IS NULL OR NOT EXISTS (SELECT 1 FROM memberships WHERE user_id = p_user AND group_id = grp) THEN
                RETURN NULL; -- only about people in the caller's own workspace
              END IF;
              RETURN (SELECT count(*) FROM memberships WHERE user_id = p_user AND group_id <> grp);
            END $$;
            REVOKE ALL ON FUNCTION identity_other_memberships(uuid) FROM PUBLIC;
            SQL);
        DB::statement('ALTER TABLE memberships NO FORCE ROW LEVEL SECURITY');
        DB::unprepared(<<<'SQL'
            DO $$
            BEGIN
              IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'uwh_app') THEN
                GRANT EXECUTE ON FUNCTION identity_other_memberships(uuid) TO uwh_app;
              END IF;
            END $$;
            SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP FUNCTION IF EXISTS identity_other_memberships(uuid)');
        DB::statement('ALTER TABLE memberships FORCE ROW LEVEL SECURITY');
        Schema::dropIfExists('privacy_requests');
    }
};
