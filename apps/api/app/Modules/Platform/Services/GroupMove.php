<?php

declare(strict_types=1);

namespace App\Modules\Platform\Services;

use App\Modules\Organisation\Contracts\WorkspaceMove;
use App\Support\Http\ProblemException;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * A cell's side of moving a workspace to another cell (Sprint 47A-2,
 * ADR-0134), driven by the control plane:
 *
 * - **leaving:** freeze (read-only), export the group's rows and its people's
 *   sign-in records into one archive, hand it over; then either clear out
 *   (moved) or unfreeze (called off);
 * - **arriving:** import the archive in one transaction, check every table's
 *   count, and go back to normal; or discard it if the move is called off.
 *
 * Built on GroupRestore's table order and forced row-level security handling.
 */
final readonly class GroupMove
{
    /** Sign-in records that belong to a person, not a group; they travel with the group's people. */
    public const PERSONAL = ['passkeys', 'social_accounts', 'known_devices', 'push_tokens'];

    /** Kept on the old cell after a move so a stale request is told to reload; removed with the archive. */
    private const KEEP_AFTER_MOVE = ['groups', 'domains'];

    public function __construct(private GroupRestore $restore, private WorkspaceMove $state) {}

    /**
     * Freezes the group and writes its archive.
     *
     * @return array{tables: array<string, int>, sha256: string, bytes: int}
     */
    public function export(string $moveId, string $groupId): array
    {
        if (! $this->state->freeze($groupId)) {
            throw new ProblemException(404, 'not-here', 'Not in this cell', 'That workspace isn’t in this cell.');
        }
        $db = $this->owner();
        $snapshot = $this->restore->export($db, $groupId);
        $people = array_column($snapshot['users'] ?? [], 'id');
        $personal = [];
        foreach (self::PERSONAL as $table) {
            $personal[$table] = $people === [] ? [] : array_map(fn (object $r): array => (array) $r,
                $db->select("select * from \"{$table}\" where user_id in (".implode(',', array_fill(0, count($people), '?')).')', $people));
        }
        $body = (string) gzencode((string) json_encode(['group' => $groupId, 'move' => $moveId, 'rows' => $snapshot, 'personal' => $personal], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), 6);
        $this->disk()->put(self::path($moveId, $groupId), $body);

        return ['tables' => array_map('count', $snapshot + $personal), 'sha256' => hash('sha256', $body), 'bytes' => strlen($body)];
    }

    /** The archive, for the control plane to carry to the new cell. */
    public function archive(string $moveId, string $groupId): string
    {
        return $this->disk()->get(self::path($moveId, $groupId)) ?? throw new ProblemException(404, 'not-found', 'No archive', 'There is no archive for that move.');
    }

    /**
     * Imports an archive in one transaction and checks every count.
     *
     * @param  array<string, int>  $expected
     * @return array<string, int> rows per table now in this cell
     */
    public function import(string $groupId, string $body, string $sha256, array $expected): array
    {
        if (! hash_equals($sha256, hash('sha256', $body))) {
            throw new ProblemException(422, 'bad-archive', 'Archive damaged', 'The archive didn’t arrive whole; nothing was changed.');
        }
        $data = json_decode((string) gzdecode($body), true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($data) || ($data['group'] ?? null) !== $groupId || ! is_array($data['rows'] ?? null)) {
            throw new ProblemException(422, 'bad-archive', 'Wrong archive', 'That archive is for another workspace; nothing was changed.');
        }
        /** @var array<string, list<array<string, mixed>>> $rows */
        $rows = $data['rows'];
        /** @var array<string, list<array<string, mixed>>> $personal */
        $personal = is_array($data['personal'] ?? null) ? $data['personal'] : [];
        $db = $this->owner();
        if ($this->here($db, $groupId)) {
            throw new ProblemException(409, 'already-here', 'Already here', 'This workspace already has data in this cell; nothing was changed.');
        }
        try {
            $this->restore->restore($db, $groupId, $rows);
            $db->transaction(function () use ($db, $personal): void {
                foreach ($personal as $table => $list) {
                    if (! in_array($table, self::PERSONAL, true)) {
                        continue;
                    }
                    foreach ($list as $row) {
                        $cols = array_keys($row);
                        $db->insert("insert into \"{$table}\" (".implode(', ', array_map(fn (string $c): string => "\"{$c}\"", $cols)).') values ('.implode(', ', array_fill(0, count($cols), '?')).') on conflict do nothing',
                            array_values(array_map(fn (mixed $v): mixed => is_bool($v) ? ($v ? 'true' : 'false') : $v, $row)));
                    }
                }
            });
        } catch (QueryException $e) {
            report($e);
            $this->discard($groupId);
            throw new ProblemException(409, 'clash', 'Can’t move here', 'Some sign-in details in this workspace already belong to other accounts in the new cell. Nothing was moved; our team has the details.');
        }

        $arrived = array_map('count', $this->restore->export($db, $groupId));
        foreach ($rows as $table => $list) {
            $want = $expected[$table] ?? count($list);
            // People who already had an account here (in another workspace) are kept, not copied.
            if (($arrived[$table] ?? 0) < $want && $table !== 'users') {
                $this->discard($groupId);
                throw new ProblemException(409, 'counts-differ', 'Counts don’t match', "After copying, {$table} has ".($arrived[$table] ?? 0)." rows instead of {$want}. Nothing was moved.");
            }
        }
        $this->state->arrived($groupId);

        return $arrived;
    }

    /** The move went through: clear out everything except what tells a stale visitor to reload. */
    public function moved(string $moveId, string $groupId): void
    {
        $this->remove($groupId, self::KEEP_AFTER_MOVE);
        $this->state->markMoved($groupId);
    }

    /** The move was called off on this (old) cell: back to normal. */
    public function cancelled(string $moveId, string $groupId): void
    {
        $this->state->unfreeze($groupId);
        $this->disk()->delete(self::path($moveId, $groupId));
    }

    /** The move was called off on this (new) cell, or the copy failed: remove what arrived. */
    public function discard(string $groupId): void
    {
        $this->remove($groupId, []);
    }

    /** After 7 days on the old cell: the last rows and the archive go. */
    public function purge(string $moveId, string $groupId): void
    {
        $this->remove($groupId, []);
        $this->disk()->delete(self::path($moveId, $groupId));
    }

    /**
     * Deletes a cancelled workspace for good (Sprint 53I, ADR-0149): every row,
     * its people who belong to no other workspace here, and its files on every
     * file disk. Only for a group whose package HQ has marked cancelled, so a
     * mistaken call can't erase a paying customer.
     *
     * @return array{rows: bool, files: int}
     */
    public function erase(string $groupId): array
    {
        $db = $this->owner();
        // Read as that group: row-level security is forced on this table.
        $status = $db->transaction(function () use ($db, $groupId): mixed {
            $db->select("select set_config('app.group_id', ?, true)", [$groupId]);

            return $db->table('organisation_entitlements')->where('group_id', $groupId)->value('status');
        });
        if ($status !== 'cancelled') {
            throw new ProblemException(409, 'not-cancelled', 'Not cancelled', 'Only a cancelled workspace can be deleted.');
        }
        $files = 0;
        foreach (self::fileDisks() as $disk) {
            $store = Storage::disk($disk);
            foreach (["{$groupId}", "documents/{$groupId}", "privacy/{$groupId}"] as $folder) {
                if ($store->directoryExists($folder)) {
                    $files += count($store->allFiles($folder));
                    $store->deleteDirectory($folder);
                }
            }
        }
        $this->remove($groupId, []);

        return ['rows' => true, 'files' => $files];
    }

    /** @return list<string> Every disk the modules keep a workspace's files on (each keyed by group id). */
    private static function fileDisks(): array
    {
        $disks = [config('uwh.work.attachments_disk', 'local'), config('uwh.inbox.attachments_disk', 'local'), config('uwh.purchasing.disk', 'local'),
            config('uwh.documents.disk', 'local'), config('uwh.branding.disk', 'brand'), config('uwh.privacy.disk', 'local')];

        return array_values(array_unique(array_filter(array_map(strval(...), $disks), fn (string $d): bool => $d !== '')));
    }

    /** @param list<string> $keep */
    private function remove(string $groupId, array $keep): void
    {
        $db = $this->owner();
        $tables = $this->restore->tables($db);
        $db->transaction(function () use ($db, $tables, $groupId, $keep): void {
            $lifted = [];
            foreach ($db->select("select relname from pg_class where relforcerowsecurity and relkind = 'r' and relnamespace = (select oid from pg_namespace where nspname = current_schema())") as $r) {
                $name = (string) ((array) $r)['relname'];
                if (in_array($name, $tables, true)) {
                    $db->statement("ALTER TABLE \"{$name}\" NO FORCE ROW LEVEL SECURITY");
                    $lifted[] = $name;
                }
            }
            // History moves with the workspace, so its append-only guards step aside for this transaction only.
            $guards = array_map(fn (object $r): array => (array) $r, $db->select("select c.relname as tbl, t.tgname as trg from pg_trigger t join pg_class c on c.oid = t.tgrelid
                where not t.tgisinternal and t.tgname like '%append_only%' and c.relnamespace = (select oid from pg_namespace where nspname = current_schema())"));
            foreach ($guards as $g) {
                $db->statement("ALTER TABLE \"{$g['tbl']}\" DISABLE TRIGGER \"{$g['trg']}\"");
            }
            $people = $db->table('memberships')->where('group_id', $groupId)->pluck('user_id')->all();
            foreach (array_reverse($tables) as $table) {
                if ($table === 'users' || in_array($table, $keep, true)) {
                    continue;
                }
                $table === 'groups'
                    ? $db->table('groups')->where('id', $groupId)->delete()
                    : $db->table($table)->where('group_id', $groupId)->delete();
            }
            // People who belong to no other workspace in this cell go too, with their sign-in records.
            $alone = $people === [] ? [] : $db->table('users')->whereIn('id', $people)->whereNotExists(fn ($q) => $q->from('memberships')->whereColumn('memberships.user_id', 'users.id'))->pluck('id')->all();
            if ($alone !== []) {
                foreach ([...self::PERSONAL, 'refresh_tokens', 'sign_in_handoffs'] as $table) {
                    if ($db->getSchemaBuilder()->hasColumn($table, 'user_id')) {
                        $db->table($table)->whereIn('user_id', $alone)->delete();
                    }
                }
                $db->table('personal_access_tokens')->where('tokenable_type', 'like', '%User')->whereIn('tokenable_id', $alone)->delete();
                $db->table('users')->whereIn('id', $alone)->delete();
            }
            foreach ($guards as $g) {
                $db->statement("ALTER TABLE \"{$g['tbl']}\" ENABLE TRIGGER \"{$g['trg']}\"");
            }
            foreach ($lifted as $table) {
                $db->statement("ALTER TABLE \"{$table}\" FORCE ROW LEVEL SECURITY");
            }
        });
    }

    /** Whether any of the group's rows are in this cell (read as that group: row-level security is forced). */
    private function here(Connection $db, string $groupId): bool
    {
        return (bool) $db->transaction(function () use ($db, $groupId): bool {
            $db->select("select set_config('app.group_id', ?, true)", [$groupId]);

            return $db->table('groups')->where('id', $groupId)->exists() || $db->table('domains')->where('group_id', $groupId)->exists();
        });
    }

    private function owner(): Connection
    {
        return DB::connection('pgsql_owner');
    }

    private function disk(): Filesystem
    {
        return Storage::disk((string) config('uwh.moves.disk', 'local'));
    }

    private static function path(string $moveId, string $groupId): string
    {
        return "moves/{$moveId}__{$groupId}.json.gz";
    }

    /** Old cells keep an archive for 7 days after a move, then remove it with the last rows. */
    public function purgeOld(int $days = 7): int
    {
        $n = 0;
        foreach ($this->disk()->files('moves') as $file) {
            if (preg_match('#^moves/([0-9a-f-]{36})__([0-9a-f-]{36})\.json\.gz$#', $file, $m) !== 1 || $this->disk()->lastModified($file) > now()->subDays($days)->getTimestamp()) {
                continue;
            }
            $this->purge($m[1], $m[2]);
            $n++;
        }

        return $n;
    }
}
