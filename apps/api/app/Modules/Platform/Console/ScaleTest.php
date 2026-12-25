<?php

declare(strict_types=1);

namespace App\Modules\Platform\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * The scale test against the 100,000-group design (Sprint 47A-3, ADR-0135).
 *
 * - **Control plane:** 100,000 workspaces over 50 cells, with an address and a
 *   finder entry each; times the lookups the edge, the finder and HQ make.
 * - **One cell:** 2,000 workspaces (one cell's share), with companies,
 *   addresses and audit history; times the reads every request makes, with
 *   row-level security on, as the application sees it.
 *
 * Everything runs in one transaction that is rolled back: nothing stays.
 * Results are written to storage/app/scale/ as JSON, with the machine they
 * ran on, because timings only mean something next to that.
 */
final class ScaleTest extends Command
{
    protected $signature = 'uwh:scale-test {--groups=100000 : Workspaces on the control plane} {--cells=50} {--cell-groups=2000 : Workspaces in one cell}
        {--audit=25 : Audit events per workspace in the cell} {--samples=300 : Timed reads per check}';

    protected $description = 'Seeds synthetic workspaces (rolled back) and times the reads that matter at 100,000 groups';

    /** @var array<string, array{p50: float, p95: float, p99: float, max: float, n: int}> */
    private array $results = [];

    public function handle(): int
    {
        $db = DB::connection('pgsql_owner');
        $groups = (int) $this->option('groups');
        $cells = (int) $this->option('cells');
        $cellGroups = (int) $this->option('cell-groups');
        $samples = (int) $this->option('samples');
        $started = microtime(true);

        $db->beginTransaction();
        try {
            $this->controlPlane($db, $groups, $cells, $samples);
            $this->cell($db, $cellGroups, (int) $this->option('audit'), $samples);
        } finally {
            $db->rollBack();
        }

        $report = [
            'ran_at' => now()->toIso8601String(),
            'machine' => ['cpus' => self::cpus(), 'postgres' => (string) ($db->selectOne('show server_version')->server_version ?? ''), 'php' => PHP_VERSION],
            'design' => ['groups' => $groups, 'cells' => $cells, 'groups_per_cell' => $cellGroups],
            'seconds' => round(microtime(true) - $started, 1),
            'results_ms' => $this->results,
        ];
        $file = 'scale/'.now()->format('Ymd-His').'.json';
        Storage::disk('local')->put($file, (string) json_encode($report, JSON_PRETTY_PRINT));
        $this->table(['Check', 'p50 ms', 'p95 ms', 'p99 ms', 'max ms', 'reads'], array_map(fn (string $k, array $r): array => [$k, $r['p50'], $r['p95'], $r['p99'], $r['max'], $r['n']], array_keys($this->results), $this->results));
        $this->info("Saved storage/app/{$file}");

        return self::SUCCESS;
    }

    private function controlPlane(Connection $db, int $groups, int $cells, int $samples): void
    {
        $this->line("Control plane: {$groups} workspaces over {$cells} cells…");
        $db->statement("insert into cp_cells (id, key, region, origin_url, signing_key, status, accepts_new_groups, kind, created_at, updated_at)
            select gen_random_uuid(), 'scale-' || i, 'fra1', 'https://scale-' || i || '.example', 'x', 'active', true, 'shared', now(), now() from generate_series(1, ?) i", [$cells]);
        $db->statement("insert into cp_groups (group_id, cell_id, slug, status, name, companies, created_at, updated_at)
            select gen_random_uuid(), (select id from cp_cells where key = 'scale-' || (1 + i % ?)), 'scale-ws-' || i, 'active', 'Scale workspace ' || i, 3, now(), now() from generate_series(1, ?) i", [$cells, $groups]);
        $db->statement("insert into cp_hosts (host, group_id, is_primary, created_at, updated_at) select slug || '.uwh.test', group_id, true, now(), now() from cp_groups where slug like 'scale-ws-%'");
        $db->statement("insert into cp_finder_entries (identifier_hash, group_id, created_at, updated_at) select md5(slug), group_id, now(), now() from cp_groups where slug like 'scale-ws-%'");
        $db->statement('analyze cp_groups');
        $db->statement('analyze cp_hosts');
        $db->statement('analyze cp_finder_entries');

        $this->time('Edge address lookup (host → cell)', $samples, function () use ($db, $groups): void {
            $db->select('select h.group_id, c.key from cp_hosts h join cp_groups g on g.group_id = h.group_id join cp_cells c on c.id = g.cell_id where h.host = ?', ['scale-ws-'.random_int(1, $groups).'.uwh.test']);
        });
        $this->time('Workspace finder (email → workspaces)', $samples, function () use ($db, $groups): void {
            $db->select('select h.host from cp_finder_entries f join cp_hosts h on h.group_id = f.group_id and h.is_primary where f.identifier_hash = md5(?) order by h.host', ['scale-ws-'.random_int(1, $groups)]);
        });
        $this->time('Where to place a sign-up (workspaces per cell)', (int) max(20, $samples / 10), function () use ($db): void {
            $db->select('select cell_id, count(*) from cp_groups group by cell_id');
        });
        $this->time('HQ customer search (name contains)', (int) max(20, $samples / 10), function () use ($db, $groups): void {
            $db->select('select group_id, name from cp_groups where name ilike ? order by name limit 50', ['%workspace '.random_int(1, $groups).'%']);
        });
        $this->time('Directory update from a cell (lock + update)', $samples, function () use ($db, $groups): void {
            $slug = 'scale-ws-'.random_int(1, $groups);
            $db->update('update cp_groups set companies = companies, updated_at = now() where group_id = (select group_id from cp_groups where slug = ? for update)', [$slug]);
        });
    }

    private function cell(Connection $db, int $groups, int $audit, int $samples): void
    {
        $this->line("One cell: {$groups} workspaces, ".($groups * 3).' companies, '.($groups * $audit).' audit events…');
        $forced = ['groups', 'companies', 'audit_events'];
        foreach ($forced as $t) {
            $db->statement("ALTER TABLE \"{$t}\" NO FORCE ROW LEVEL SECURITY");
        }
        $db->statement("insert into groups (id, name, slug, status, cell, created_at, updated_at) select gen_random_uuid(), 'Scale workspace ' || i, 'scale-cell-' || i, 'active', 'za-1', now(), now() from generate_series(1, ?) i", [$groups]);
        $db->statement("insert into domains (id, group_id, host, kind, is_primary, status, created_at, updated_at) select gen_random_uuid(), id, slug || '.uwh.test', 'platform', true, 'active', now(), now() from groups where slug like 'scale-cell-%'");
        $db->statement("insert into companies (id, group_id, name, created_at, updated_at) select gen_random_uuid(), g.id, 'Company ' || n, now(), now() from groups g cross join generate_series(1, 3) n where g.slug like 'scale-cell-%'");
        $db->statement("insert into audit_events (id, group_id, actor_name, actor_type, action, subject_type, occurred_at) select gen_random_uuid(), g.id, 'Scale', 'user', 'work.job.updated', 'job', now() - (n || ' minutes')::interval from groups g cross join generate_series(1, ?) n where g.slug like 'scale-cell-%'", [$audit]);
        $ids = array_column(array_map(fn (object $r): array => (array) $r, $db->select("select id from groups where slug like 'scale-cell-%'")), 'id');
        foreach ($forced as $t) {
            $db->statement("ALTER TABLE \"{$t}\" FORCE ROW LEVEL SECURITY"); // back on: the reads below see what the app sees
            $db->statement("analyze \"{$t}\"");
        }
        $pick = fn (): string => (string) $ids[random_int(0, count($ids) - 1)];

        $this->time('Address → workspace (every request)', $samples, function () use ($db, $groups): void {
            $db->select("select group_id, company_id from domains where host = ? and status = 'active'", ['scale-cell-'.random_int(1, $groups).'.uwh.test']);
        });
        $this->time('A workspace’s companies (row-level security on)', $samples, function () use ($db, $pick): void {
            $db->select("select set_config('app.group_id', ?, true)", [$pick()]);
            $db->select('select id, name from companies order by name');
        });
        $this->time('Latest 50 audit events (row-level security on)', $samples, function () use ($db, $pick): void {
            $db->select("select set_config('app.group_id', ?, true)", [$pick()]);
            $db->select('select id, action, occurred_at from audit_events order by occurred_at desc limit 50');
        });
    }

    /** Processors this ran on, read from the system rather than a shell. */
    private static function cpus(): int
    {
        $info = @file_get_contents('/proc/cpuinfo');

        return is_string($info) ? max(1, substr_count($info, "\nprocessor") + (str_starts_with($info, 'processor') ? 1 : 0)) : 0;
    }

    private function time(string $label, int $n, callable $read): void
    {
        $read(); // warm up
        $ms = [];
        for ($i = 0; $i < $n; $i++) {
            $t = hrtime(true);
            $read();
            $ms[] = (hrtime(true) - $t) / 1e6;
        }
        sort($ms);
        $at = fn (float $q): float => round($ms[(int) min(count($ms) - 1, floor($q * count($ms)))], 2);
        $this->results[$label] = ['p50' => $at(0.5), 'p95' => $at(0.95), 'p99' => $at(0.99), 'max' => round((float) end($ms), 2), 'n' => $n];
        $this->line(sprintf('  %-52s p95 %6.2f ms', $label, $this->results[$label]['p95']));
    }
}
