<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Sprint 39B (ADR-0110): changes to money are records the Tax Administration
 * Act (section 29) asks to be kept for five years, so finance events are
 * never pruned before five years, whatever the group's shorter setting.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION audit_prune(default_days integer) RETURNS bigint
              LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
            DECLARE removed bigint;
            BEGIN
              PERFORM set_config('audit.pruning', 'on', true);
              DELETE FROM audit_events e
               WHERE e.occurred_at < now() - make_interval(days => GREATEST(
                       CASE WHEN e.action ~ '^(accounting|billing|purchasing|payroll)\.' THEN 1826 ELSE 90 END,
                       COALESCE((SELECT s.retention_days FROM audit_settings s WHERE s.group_id = e.group_id), default_days)));
              GET DIAGNOSTICS removed = ROW_COUNT;
              PERFORM set_config('audit.pruning', 'off', true);
              RETURN removed;
            END $$;
            REVOKE ALL ON FUNCTION audit_prune(integer) FROM PUBLIC;
            SQL);
    }

    public function down(): void
    {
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
    }
};
