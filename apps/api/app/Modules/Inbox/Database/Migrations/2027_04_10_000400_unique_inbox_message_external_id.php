<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * One message per provider id in a mailbox: Meta retries webhooks in parallel,
 * and the check-then-insert let two copies in. Existing copies are kept (no
 * message is deleted); only the later copies give up the provider id, so the
 * index can be built. New copies are ignored on insert (insert-or-ignore).
 */
return new class extends Migration
{
    public function up(): void
    {
        // The policies hide every row without a workspace; lift them for this one fix-up (in this transaction only).
        DB::statement('ALTER TABLE inbox_messages NO FORCE ROW LEVEL SECURITY');
        DB::statement(<<<'SQL'
            UPDATE inbox_messages m SET external_id = NULL
            FROM (
                SELECT id, row_number() OVER (PARTITION BY mailbox_id, external_id ORDER BY created_at, id) AS n
                FROM inbox_messages WHERE external_id IS NOT NULL
            ) d
            WHERE m.id = d.id AND d.n > 1
            SQL);
        DB::statement('ALTER TABLE inbox_messages FORCE ROW LEVEL SECURITY');
        DB::statement('CREATE UNIQUE INDEX inbox_messages_mailbox_external_unique ON inbox_messages (mailbox_id, external_id) WHERE external_id IS NOT NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS inbox_messages_mailbox_external_unique');
    }
};
