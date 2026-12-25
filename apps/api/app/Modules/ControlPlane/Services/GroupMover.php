<?php

declare(strict_types=1);

namespace App\Modules\ControlPlane\Services;

use App\Modules\ControlPlane\Contracts\EdgeRoutePublisher;
use App\Modules\ControlPlane\Contracts\GroupMoves;
use App\Modules\ControlPlane\Events\GroupMoved;
use App\Modules\ControlPlane\Jobs\MoveGroup;
use App\Modules\ControlPlane\Models\Cell;
use App\Modules\ControlPlane\Models\CellMove;
use App\Modules\ControlPlane\Models\DirectoryGroup;
use App\Modules\ControlPlane\Models\DirectoryHost;
use App\Support\Http\ProblemException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Moves a workspace from one cell to another (Sprint 47A-2, ADR-0134):
 *
 * 1. **export:** the old cell makes it read-only and writes an archive;
 * 2. **carry:** we fetch the archive and check its fingerprint;
 * 3. **import:** the new cell loads it in one transaction and checks every table's count;
 * 4. **switch:** the directory and the edge point every address at the new cell;
 * 5. **clear:** the old cell keeps only what tells a stale visitor to reload (gone after 7 days).
 *
 * Anything that fails before the switch calls the move off on both cells,
 * and the workspace carries on where it was.
 */
final readonly class GroupMover implements GroupMoves
{
    public function __construct(private CellClient $cells, private EdgeRoutePublisher $edge) {}

    public function start(string $groupId, string $toCellId, string $requestedBy): array
    {
        $group = DirectoryGroup::query()->find($groupId) ?? throw new ProblemException(404, 'not-found', 'Customer not found', 'That customer doesn’t exist.');
        $to = Cell::query()->find($toCellId) ?? throw new ProblemException(404, 'not-found', 'Cell not found', 'That cell doesn’t exist.');
        if ($group->cell_id === $to->id) {
            throw new ProblemException(422, 'same-cell', 'Already there', 'This workspace is already in that cell.');
        }
        if (! in_array($to->id, array_column($this->destinations($groupId), 'id'), true)) {
            throw new ProblemException(422, 'not-allowed', 'Can’t move there', 'That cell isn’t live, or belongs to another customer.');
        }
        try {
            $move = CellMove::query()->create(['group_id' => $groupId, 'from_cell_id' => $group->cell_id, 'to_cell_id' => $to->id, 'requested_by' => mb_substr($requestedBy, 0, 120)]);
        } catch (UniqueConstraintViolationException) {
            throw new ProblemException(409, 'already-moving', 'Already moving', 'This workspace is already being moved.');
        }
        MoveGroup::dispatch($move->id)->afterCommit();

        return $this->present($move->refresh());
    }

    public function forGroup(string $groupId): array
    {
        return array_values(CellMove::query()->where('group_id', $groupId)->latest()->limit(20)->get()->map(fn (CellMove $m): array => $this->present($m))->all());
    }

    public function destinations(string $groupId): array
    {
        return array_values(Cell::query()->where('status', 'active')
            ->where(fn ($q) => $q->where(fn ($s) => $s->where('kind', 'shared')->where('accepts_new_groups', true))->orWhere('dedicated_group_id', $groupId))
            ->whereNotIn('id', DirectoryGroup::query()->whereKey($groupId)->pluck('cell_id'))->orderBy('key')->get()
            ->map(fn (Cell $c): array => ['id' => $c->id, 'key' => $c->key, 'kind' => $c->kind, 'dedicated_group_id' => $c->dedicated_group_id])->all());
    }

    /** The job: every step in order; on a failure before the switch, call it off on both cells. */
    public function run(string $moveId): void
    {
        $move = CellMove::query()->find($moveId);
        if ($move === null || $move->status !== 'waiting') {
            return;
        }
        $from = Cell::query()->findOrFail($move->from_cell_id);
        $to = Cell::query()->findOrFail($move->to_cell_id);
        $group = $move->group_id;
        $move->forceFill(['status' => 'copying', 'started_at' => now()])->save();
        $switched = false;
        try {
            $exported = $this->cells->post($from, "moves/{$move->id}/export", ['group_id' => $group])->json('data');
            $tables = is_array($exported) && is_array($exported['tables'] ?? null) ? array_map('intval', $exported['tables']) : [];
            $sha = is_array($exported) ? (string) ($exported['sha256'] ?? '') : '';
            $move->forceFill(['tables' => $tables, 'bytes' => is_array($exported) ? (int) ($exported['bytes'] ?? 0) : 0])->save();
            $this->step($move, 'export');

            $archive = $this->cells->post($from, "moves/{$move->id}/archive", ['group_id' => $group])->body();
            if (! hash_equals($sha, hash('sha256', $archive))) {
                throw new ProblemException(422, 'bad-archive', 'Archive damaged', 'The archive changed on the way. Nothing was moved.');
            }
            $this->step($move, 'carry');

            $this->cells->post($to, "moves/{$move->id}/import", ['group_id' => $group, 'sha256' => $sha, 'expected' => $tables, 'archive' => base64_encode($archive)], 900);
            $this->step($move, 'import');

            $move->forceFill(['status' => 'switching'])->save();
            DB::transaction(function () use ($group, $to): void {
                DirectoryGroup::query()->whereKey($group)->update(['cell_id' => $to->id]);
            });
            $switched = true;
            foreach (DirectoryHost::query()->where('group_id', $group)->pluck('host') as $host) {
                $this->edge->put((string) $host, ['cell' => $to->key, 'group' => $group]);
            }
            $this->step($move, 'switch');

            try {
                $this->cells->post($from, "moves/{$move->id}/finish", ['group_id' => $group, 'outcome' => 'moved']);
                $this->step($move, 'clear');
            } catch (ProblemException $e) {
                // The workspace already runs in its new cell; the old copy is cleared by its 7-day purge.
                $this->step($move, 'clear', 'later');
            }
            $move->forceFill(['status' => 'done', 'finished_at' => now()])->save();
            GroupMoved::dispatch($move->id, $group, $from->key, $to->key, $tables);
        } catch (\Throwable $e) {
            report($e);
            $move->forceFill(['status' => $switched ? 'done' : 'failed', 'error' => mb_substr($e instanceof ProblemException ? $e->detail : 'Something went wrong while moving.', 0, 500), 'finished_at' => now()])->save();
            if (! $switched) {
                foreach ([[$to, 'discard'], [$from, 'cancelled']] as [$cell, $outcome]) {
                    try {
                        $this->cells->post($cell, "moves/{$move->id}/finish", ['group_id' => $group, 'outcome' => $outcome], 120);
                    } catch (\Throwable $inner) {
                        report($inner);
                    }
                }
            }
        }
    }

    private function step(CellMove $move, string $step, string $status = 'done'): void
    {
        $move->steps = [...$move->steps, ['step' => $step, 'status' => $status, 'at' => now()->toIso8601String()]];
        $move->save();
    }

    /** @return array<string, mixed> */
    private function present(CellMove $m): array
    {
        $keys = Cell::query()->whereIn('id', [$m->from_cell_id, $m->to_cell_id])->pluck('key', 'id');
        $done = array_column($m->steps, 'status', 'step');

        return ['id' => $m->id, 'group_id' => $m->group_id, 'from' => $keys[$m->from_cell_id] ?? null, 'to' => $keys[$m->to_cell_id] ?? null, 'status' => $m->status,
            // A failed move stops at its first unfinished step; the ones after it never started.
            'steps' => array_map(fn (string $s): array => ['step' => $s, 'status' => $done[$s]
                ?? ($m->status === 'failed' && $s === collect(CellMove::STEPS)->first(fn (string $x): bool => ! isset($done[$x])) ? 'stopped' : 'waiting')], CellMove::STEPS),
            'rows' => array_sum($m->tables), 'bytes' => $m->bytes, 'error' => $m->error, 'requested_by' => $m->requested_by,
            'created_at' => $m->created_at->toIso8601String(), 'finished_at' => $m->finished_at?->toIso8601String()];
    }
}
