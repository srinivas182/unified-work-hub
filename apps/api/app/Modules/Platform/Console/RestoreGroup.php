<?php

declare(strict_types=1);

namespace App\Modules\Platform\Console;

use App\Modules\Platform\Services\GroupRestore;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Puts one customer group back as it was in a backup (Sprint 31B,
 * docs/operations/disaster-recovery.md). Restore the backup whole into a
 * separate database first, then:
 *
 *   php artisan uwh:restore-group <group-id> --from=restored        (shows what would change)
 *   php artisan uwh:restore-group <group-id> --from=restored --apply
 *
 * `--from` is a connection name in config/database.php (for example one
 * built from RESTORE_DATABASE_URL); the live side always uses pgsql_owner.
 */
final class RestoreGroup extends Command
{
    protected $signature = 'uwh:restore-group {group : The group id} {--from= : Connection holding the restored backup} {--apply : Change the live database}';

    protected $description = 'Restore one customer group from a restored backup, without touching other groups';

    public function handle(GroupRestore $restore): int
    {
        $group = (string) $this->argument('group');
        $from = (string) $this->option('from');
        if ($from === '' || $from === 'pgsql_owner' || $from === config('database.default')) {
            $this->error('Give --from: the connection of the database the backup was restored into (never the live one).');

            return self::INVALID;
        }
        $started = microtime(true);
        $snapshot = $restore->export(DB::connection($from), $group);
        if (($snapshot['groups'] ?? []) === []) {
            $this->error('That group isn’t in the backup.');

            return self::FAILURE;
        }
        $live = DB::connection('pgsql_owner');
        $changes = $restore->compare($live, $group, $snapshot);
        $this->table(['Table', 'Put back', 'Changed since', 'Added since (removed)'], array_map(fn (string $t, array $c): array => [$t, $c['back'], $c['changed'], $c['newer']], array_keys($changes), $changes));
        if (! $this->option('apply')) {
            $this->info(sprintf('%d tables differ. Nothing changed; add --apply to restore.', count($changes)));

            return self::SUCCESS;
        }
        $counts = $restore->restore($live, $group, $snapshot);
        $this->info(sprintf('Restored %d rows, removed %d newer rows, kept %d held by history, in %.1f s.', $counts['restored'], $counts['removed'], $counts['kept'], microtime(true) - $started));

        return self::SUCCESS;
    }
}
