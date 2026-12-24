<?php

declare(strict_types=1);

namespace App\Modules\Platform\Services;

use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use RuntimeException;

/**
 * Restores one customer group from a backup without touching any other group
 * (Sprint 31B, ADR-0083). The backup is first restored whole into a separate
 * database (infra/dr/drill.sh); this copies one group's rows from there into
 * the live database:
 *
 * - every table with a group_id, plus the group itself and its members' user
 *   accounts (inserted only if missing: accounts are shared between groups);
 * - rows in the backup are put back as they were (insert or update by
 *   primary key); rows created since the backup are removed, children first;
 * - append-only history (audit log, signing events, published workflow
 *   versions) is never removed or changed, only missing rows added.
 *
 * Runs as the schema owner. Forced row-level security is lifted inside the
 * transaction and forced again before it commits (a rollback undoes it too),
 * so no other session ever sees it off.
 */
final class GroupRestore
{
    /** Tables that are never changed, only added to. */
    public const APPEND_ONLY = ['audit_events', 'doc_events', 'wf_versions'];

    /** Never part of a cell's group restore. */
    private const SKIP_PREFIXES = ['hq_', 'cp_'];

    /**
     * Reads one group's rows from a database (normally a restored backup).
     *
     * @return array<string, list<array<string, mixed>>> table => rows, parents first
     */
    public function export(Connection $from, string $groupId): array
    {
        self::assertUuid($groupId);
        $tables = $this->tables($from);
        $snapshot = [];

        $from->beginTransaction();
        try {
            $this->liftForcedRls($from, $tables);
            foreach ($tables as $table) {
                $snapshot[$table] = match ($table) {
                    'groups' => $this->rows($from, 'select * from "groups" where id = ?', [$groupId]),
                    'users' => $this->rows($from, 'select u.* from "users" u where u.id in (select m.user_id from "memberships" m where m.group_id = ?)', [$groupId]),
                    default => $this->rows($from, "select * from \"{$table}\" where group_id = ?", [$groupId]),
                };
            }
        } finally {
            $from->rollBack(); // read-only: puts forced row-level security straight back
        }

        return $snapshot;
    }

    /**
     * What a restore would change, table by table: rows to put back, rows
     * that differ, and rows added since the backup.
     *
     * @param  array<string, list<array<string, mixed>>>  $snapshot
     * @return array<string, array{back: int, changed: int, newer: int}>
     */
    public function compare(Connection $to, string $groupId, array $snapshot): array
    {
        $now = $this->export($to, $groupId);
        $out = [];
        foreach ($snapshot as $table => $rows) {
            $key = $this->primaryKey($to, $table);
            $then = [];
            foreach ($rows as $r) {
                $then[self::keyOf($r, $key)] = hash('sha256', (string) json_encode($r));
            }
            $current = [];
            foreach ($now[$table] ?? [] as $r) {
                $current[self::keyOf($r, $key)] = hash('sha256', (string) json_encode($r));
            }
            $back = count(array_diff_key($then, $current));
            $newer = count(array_diff_key($current, $then));
            $changed = count(array_filter(array_intersect_key($then, $current), fn (string $hash, string $k): bool => $current[$k] !== $hash, ARRAY_FILTER_USE_BOTH));
            if ($back + $newer + $changed > 0) {
                $out[$table] = ['back' => $back, 'changed' => $changed, 'newer' => $newer];
            }
        }

        return $out;
    }

    /**
     * Puts the group back as it was in the snapshot, in one transaction.
     *
     * @param  array<string, list<array<string, mixed>>>  $snapshot
     * @return array{restored: int, removed: int, kept: int}
     */
    public function restore(Connection $to, string $groupId, array $snapshot): array
    {
        self::assertUuid($groupId);
        $tables = $this->tables($to);
        $unknown = array_diff(array_keys($snapshot), $tables);
        if ($unknown !== []) {
            throw new RuntimeException('The backup has tables this database doesn’t: '.implode(', ', $unknown).'. Restore into a matching version first.');
        }
        foreach ($snapshot as $table => $rows) {
            foreach ($rows as $row) {
                $owner = $table === 'groups' ? ($row['id'] ?? null) : ($table === 'users' ? $groupId : ($row['group_id'] ?? null));
                if ($owner !== $groupId) {
                    throw new RuntimeException("The backup holds a row of another group in {$table}; nothing was changed.");
                }
            }
        }

        $counts = ['restored' => 0, 'removed' => 0, 'kept' => 0];
        $to->beginTransaction();
        try {
            $lifted = $this->liftForcedRls($to, $tables);

            // Rows created since the backup go, children first. Shared accounts and history stay.
            foreach (array_reverse($tables) as $table) {
                if (in_array($table, ['users', 'groups'], true) || in_array($table, self::APPEND_ONLY, true)) {
                    continue;
                }
                $key = $this->primaryKey($to, $table);
                $keep = array_map(fn (array $r): string => self::keyOf($r, $key), $snapshot[$table] ?? []);
                foreach ($this->rows($to, 'select '.implode(', ', array_map(fn (string $c): string => "\"{$c}\"", $key))." from \"{$table}\" where group_id = ?", [$groupId]) as $row) {
                    if (in_array(self::keyOf($row, $key), $keep, true)) {
                        continue;
                    }
                    $to->statement('SAVEPOINT restore_row');
                    try {
                        $to->delete("delete from \"{$table}\" where ".implode(' and ', array_map(fn (string $c): string => "\"{$c}\" = ?", $key)), array_values($row));
                        $to->statement('RELEASE SAVEPOINT restore_row');
                        $counts['removed']++;
                    } catch (QueryException) {
                        $to->statement('ROLLBACK TO SAVEPOINT restore_row'); // held by history that can't change
                        $counts['kept']++;
                    }
                }
            }

            // Then every row in the backup, parents first.
            foreach ($tables as $table) {
                $key = $this->primaryKey($to, $table);
                foreach ($snapshot[$table] ?? [] as $row) {
                    $columns = array_keys($row);
                    $quoted = implode(', ', array_map(fn (string $c): string => "\"{$c}\"", $columns));
                    $marks = implode(', ', array_fill(0, count($columns), '?'));
                    $conflict = implode(', ', array_map(fn (string $c): string => "\"{$c}\"", $key));
                    $update = array_diff($columns, $key);
                    $action = $table === 'users' || in_array($table, self::APPEND_ONLY, true) || $update === []
                        ? 'do nothing'
                        : 'do update set '.implode(', ', array_map(fn (string $c): string => "\"{$c}\" = excluded.\"{$c}\"", $update));
                    $to->insert("insert into \"{$table}\" ({$quoted}) values ({$marks}) on conflict ({$conflict}) {$action}", array_values(array_map(self::bindable(...), $row)));
                    $counts['restored']++;
                }
            }
            foreach ($lifted as $table) {
                $to->statement("ALTER TABLE \"{$table}\" FORCE ROW LEVEL SECURITY"); // back on before anyone else sees the data
            }
            $to->commit();
        } catch (\Throwable $e) {
            $to->rollBack();
            throw $e;
        }

        return $counts;
    }

    /**
     * Tables in a group's restore, parents before children.
     *
     * @return list<string>
     */
    public function tables(Connection $db): array
    {
        $names = array_map(fn (object $r): string => (string) ((array) $r)['relname'], $db->select(
            "select c.relname from pg_class c join pg_namespace n on n.oid = c.relnamespace
              where n.nspname = current_schema() and c.relkind = 'r'
                and (c.relname in ('groups', 'users') or exists (select 1 from information_schema.columns x
                     where x.table_schema = n.nspname and x.table_name = c.relname and x.column_name = 'group_id'))
              order by c.relname"));
        $names = array_values(array_filter($names, function (string $t): bool {
            foreach (self::SKIP_PREFIXES as $prefix) {
                if (str_starts_with($t, $prefix)) {
                    return false;
                }
            }

            return true;
        }));
        $parents = array_fill_keys($names, []);
        foreach ($db->select("select c.relname as child, p.relname as parent from pg_constraint con
                join pg_class c on c.oid = con.conrelid join pg_class p on p.oid = con.confrelid
                where con.contype = 'f' and con.conrelid <> con.confrelid") as $fk) {
            if (isset($parents[$fk->child], $parents[$fk->parent])) {
                $parents[$fk->child][] = (string) $fk->parent;
            }
        }

        $ordered = [];
        $visiting = [];
        $visit = function (string $t) use (&$visit, &$ordered, &$visiting, $parents): void {
            if (in_array($t, $ordered, true)) {
                return;
            }
            if (isset($visiting[$t])) {
                throw new RuntimeException("Tables reference each other in a loop at {$t}; a group restore can’t order them.");
            }
            $visiting[$t] = true;
            foreach ($parents[$t] as $p) {
                $visit($p);
            }
            unset($visiting[$t]);
            $ordered[] = $t;
        };
        foreach ($names as $t) {
            $visit($t);
        }

        return $ordered;
    }

    /**
     * @param  list<string>  $tables
     * @return list<string> the tables it lifted, to force again
     */
    private function liftForcedRls(Connection $db, array $tables): array
    {
        $lifted = [];
        foreach ($db->select("select relname from pg_class where relforcerowsecurity and relkind = 'r' and relnamespace = (select oid from pg_namespace where nspname = current_schema())") as $r) {
            $name = (string) ((array) $r)['relname'];
            if (in_array($name, $tables, true)) {
                $db->statement("ALTER TABLE \"{$name}\" NO FORCE ROW LEVEL SECURITY");
                $lifted[] = $name;
            }
        }

        return $lifted;
    }

    /** @return list<string> */
    private function primaryKey(Connection $db, string $table): array
    {
        return array_values(array_map(fn (object $r): string => (string) ((array) $r)['attname'], $db->select(
            'select a.attname from pg_index i join pg_attribute a on a.attrelid = i.indrelid and a.attnum = any(i.indkey)
              where i.indrelid = ?::regclass and i.indisprimary order by array_position(i.indkey, a.attnum)', ['"'.$table.'"'])));
    }

    /**
     * @param  list<mixed>  $bindings
     * @return list<array<string, mixed>>
     */
    private function rows(Connection $db, string $sql, array $bindings): array
    {
        /** @var list<array<string, mixed>> */
        return array_values(array_map(fn (object $r): array => (array) $r, $db->select($sql, $bindings)));
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  list<string>  $key
     */
    private static function keyOf(array $row, array $key): string
    {
        return implode("\x1f", array_map(fn (string $c): string => (string) ($row[$c] ?? ''), $key));
    }

    private static function bindable(mixed $value): mixed
    {
        return is_bool($value) ? ($value ? 'true' : 'false') : $value;
    }

    private static function assertUuid(string $id): void
    {
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $id) !== 1) {
            throw new RuntimeException('That isn’t a group id.');
        }
    }
}
