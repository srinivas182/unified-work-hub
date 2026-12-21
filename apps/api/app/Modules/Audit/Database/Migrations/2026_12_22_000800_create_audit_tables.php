<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Audit log v1 (threat model T9, ADR-0020): append-only.
 *
 * - The application role can insert and read, never update or delete
 *   (privileges revoked, and a trigger refuses changes for every role).
 * - Old events are removed only by audit_prune(), which keeps each group's
 *   retention setting (never less than 90 days).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_events', function (Blueprint $table): void {
            $table->uuid('id')->primary(); // UUID v7: time-ordered
            $table->uuid('group_id');
            $table->uuid('company_id')->nullable(); // null = group-wide event
            $table->uuid('actor_id')->nullable(); // null = the system
            $table->string('actor_name', 120)->nullable(); // kept so the log stays readable
            $table->string('actor_type', 20)->default('person'); // person, system, api
            $table->string('action', 80);
            $table->string('subject_type', 40)->nullable();
            $table->uuid('subject_id')->nullable();
            $table->jsonb('changes')->default('{}');
            $table->ipAddress('ip')->nullable();
            $table->string('device', 160)->nullable();
            $table->timestampTz('occurred_at', 3)->useCurrent();
            $table->index(['group_id', 'occurred_at']);
            $table->index(['group_id', 'company_id', 'occurred_at']);
            $table->index(['group_id', 'actor_id', 'occurred_at']);
            $table->index(['group_id', 'subject_type', 'subject_id']);
        });
        Rls::enable('audit_events', companyScoped: true, groupWideRows: true);

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION audit_events_append_only() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
              IF TG_OP = 'DELETE' AND current_setting('audit.pruning', true) = 'on' THEN
                RETURN OLD;
              END IF;
              RAISE EXCEPTION 'audit_events is append-only' USING ERRCODE = 'insufficient_privilege';
            END $$;

            CREATE TRIGGER audit_events_append_only BEFORE UPDATE OR DELETE ON audit_events
              FOR EACH ROW EXECUTE FUNCTION audit_events_append_only();
            CREATE TRIGGER audit_events_no_truncate BEFORE TRUNCATE ON audit_events
              FOR EACH STATEMENT EXECUTE FUNCTION audit_events_append_only();
            SQL);

        Schema::create('audit_settings', function (Blueprint $table): void {
            $table->uuid('group_id')->primary();
            $table->unsignedSmallInteger('retention_days')->default(365);
            $table->timestamps();
        });
        Rls::enable('audit_settings');

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION audit_prune(default_days integer) RETURNS bigint
              LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
            DECLARE removed bigint;
            BEGIN
              PERFORM set_config('audit.pruning', 'on', true);
              DELETE FROM audit_events e
               WHERE e.occurred_at < now() - make_interval(days => GREATEST(90, COALESCE(
                       (SELECT s.retention_days FROM audit_settings s WHERE s.group_id = e.group_id), default_days)));
              GET DIAGNOSTICS removed = ROW_COUNT;
              PERFORM set_config('audit.pruning', 'off', true);
              RETURN removed;
            END $$;
            REVOKE ALL ON FUNCTION audit_prune(integer) FROM PUBLIC;
            SQL);

        // audit_prune() runs as the owner role across all groups. Row-level
        // security stays on for the application role (which has no DELETE
        // privilege here); only the owner, used by migrations and this
        // function, is exempt.
        DB::statement('ALTER TABLE audit_events NO FORCE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE audit_settings NO FORCE ROW LEVEL SECURITY');

        DB::unprepared(<<<'SQL'
            DO $$
            BEGIN
              IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'uwh_app') THEN
                REVOKE UPDATE, DELETE, TRUNCATE ON audit_events FROM uwh_app;
                GRANT EXECUTE ON FUNCTION audit_prune(integer) TO uwh_app;
              END IF;
            END $$;
            SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP FUNCTION IF EXISTS audit_prune(integer)');
        Schema::dropIfExists('audit_settings');
        DB::unprepared('DROP TABLE IF EXISTS audit_events');
        DB::unprepared('DROP FUNCTION IF EXISTS audit_events_append_only()');
    }
};
