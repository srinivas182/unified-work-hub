<?php

declare(strict_types=1);

namespace App\Modules\ControlPlane\Services;

use App\Modules\ControlPlane\Contracts\CellFleet;
use App\Modules\ControlPlane\Contracts\EdgeRoutePublisher;
use App\Modules\ControlPlane\Events\CellReady;
use App\Modules\ControlPlane\Models\Cell;
use App\Modules\ControlPlane\Models\DirectoryGroup;
use App\Support\Http\ProblemException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Cells on demand (Sprint 47A, ADR-0133). A requested cell waits with a
 * ticket; the pipeline reports each step with it, collects the signing key
 * once, and the cell goes live when its health check passes.
 */
final readonly class CellProvisioning implements CellFleet
{
    /** How long a ticket lasts: long enough for a slow cluster build. */
    private const TICKET_HOURS = 4;

    public function __construct(private EdgeRoutePublisher $edge, private CellPlacement $placement) {}

    public function all(): array
    {
        $counts = DirectoryGroup::query()->selectRaw('cell_id, count(*) as n')->groupBy('cell_id')->pluck('n', 'cell_id');

        return array_values(Cell::query()->orderByRaw("case kind when 'shared' then 0 else 1 end")->orderBy('key')->get()
            ->map(fn (Cell $c): array => $this->present($c, (int) ($counts[$c->id] ?? 0)))->all());
    }

    public function capacity(): array
    {
        return $this->placement->summary();
    }

    public function safeguardsRequired(): bool
    {
        return CellPlacement::safeguardsRequired();
    }

    public function requireSafeguards(bool $on): void
    {
        DB::table('cp_settings')->updateOrInsert(['key' => 'require_safeguards'], ['value' => $on ? '1' : '0', 'updated_at' => now(), 'created_at' => now()]);
        $this->placement->refresh();
    }

    public function find(string $cellId): ?array
    {
        $cell = Cell::query()->find($cellId);

        return $cell === null ? null : $this->present($cell, DirectoryGroup::query()->where('cell_id', $cell->id)->count());
    }

    public function request(array $spec): array
    {
        return DB::transaction(function () use ($spec): array {
            if ($spec['dedicated_group_id'] !== null && Cell::query()->where('dedicated_group_id', $spec['dedicated_group_id'])->whereIn('status', ['provisioning', 'active'])->exists()) {
                throw new ProblemException(409, 'already-dedicated', 'Already has its own cell', 'This customer already has an enterprise cell, or one is being built.');
            }
            $prefix = self::prefix($spec['region']);
            // One new cell key at a time, so two requests can't take the same number.
            DB::select('select pg_advisory_xact_lock(4701)');
            // Enterprise cells are za-e1, za-e2…; shared cells carry on from za-1, za-2…
            $mark = $spec['kind'] === 'enterprise' ? 'e' : '';
            $taken = Cell::query()->where('key', 'like', "{$prefix}-%")->pluck('key')
                ->map(fn (string $k): ?int => preg_match('/^'.$prefix.'-'.$mark.'(\\d+)$/', $k, $m) === 1 ? (int) $m[1] : null)->filter()->max() ?? 0;
            $key = "{$prefix}-{$mark}".($taken + 1);
            $cell = Cell::query()->create(['key' => $key, 'region' => $spec['region'], 'origin_url' => self::origin($key), 'signing_key' => Str::random(64),
                'status' => 'provisioning', 'accepts_new_groups' => false, 'kind' => $spec['kind'], 'dedicated_group_id' => $spec['dedicated_group_id'],
                'size' => $spec['size'], 'steps' => [], 'requested_by' => mb_substr($spec['requested_by'], 0, 120)]);
            $cell->forceFill(['move_group_when_ready' => ($spec['move_group_when_ready'] ?? false) && $spec['dedicated_group_id'] !== null])->save();

            return ['id' => $cell->id, 'key' => $key, 'origin_url' => $cell->origin_url, 'ticket' => $this->ticket($cell)];
        });
    }

    public function retry(string $cellId): array
    {
        $cell = Cell::query()->find($cellId) ?? throw new ProblemException(404, 'not-found', 'Not found', 'That cell doesn’t exist.');
        if ($cell->status !== 'provisioning' && $cell->status !== 'failed') {
            throw new ProblemException(409, 'not-building', 'Already built', 'Only a cell that is being built or failed can start again.');
        }
        // A new signing key: whatever the failed run collected is no longer good.
        $cell->forceFill(['status' => 'provisioning', 'steps' => [], 'failed_at' => null, 'secret_collected_at' => null, 'signing_key' => Str::random(64)])->save();

        return ['id' => $cell->id, 'key' => $cell->key, 'origin_url' => $cell->origin_url, 'ticket' => $this->ticket($cell)];
    }

    /** The pipeline, holding a ticket: which cell it's for, or a refusal that says nothing about whether it exists. */
    public function cellForTicket(string $key, string $ticket): Cell
    {
        $cell = Cell::query()->where('key', $key)->first();
        if ($cell === null || $cell->provision_ticket_hash === null || $cell->provision_ticket_expires_at === null || $cell->provision_ticket_expires_at->isPast()
            || ! hash_equals($cell->provision_ticket_hash, hash('sha256', $ticket))) {
            throw new ProblemException(401, 'bad-ticket', 'Not allowed', 'This ticket isn’t valid.');
        }

        return $cell;
    }

    /** The cell's signing key, handed to the pipeline once, to store as the cell's secret. */
    public function collectSecret(Cell $cell): string
    {
        return DB::transaction(function () use ($cell): string {
            $locked = Cell::query()->lockForUpdate()->findOrFail($cell->id);
            if ($locked->secret_collected_at !== null) {
                throw new ProblemException(409, 'already-collected', 'Already collected', 'The key was handed over once. Start the build again for a new one.');
            }
            $locked->forceFill(['secret_collected_at' => now()])->save();

            return $locked->signing_key;
        });
    }

    /**
     * The pipeline reports a step. A failed step fails the build; a passed health check makes the cell live.
     *
     * @return array<string, mixed>
     */
    public function report(Cell $cell, string $step, string $status, ?string $detail): array
    {
        if ($cell->status !== 'provisioning') {
            throw new ProblemException(409, 'not-building', 'Not being built', 'This cell isn’t being built.');
        }
        $steps = array_values(array_filter($cell->steps, fn (array $s): bool => $s['step'] !== $step));
        $steps[] = ['step' => $step, 'status' => $status, 'detail' => $detail !== null ? mb_substr(strip_tags($detail), 0, 300) : null, 'at' => now()->toIso8601String()];
        usort($steps, fn (array $a, array $b): int => array_search($a['step'], Cell::STEPS, true) <=> array_search($b['step'], Cell::STEPS, true));
        $cell->steps = $steps;
        if ($status === 'failed') {
            $cell->forceFill(['status' => 'failed', 'failed_at' => now(), 'provision_ticket_hash' => null]);
        }
        $live = $step === 'health' && $status === 'done';
        if ($live) {
            $missing = array_diff(Cell::STEPS, array_column(array_filter($steps, fn (array $s): bool => $s['status'] === 'done'), 'step'));
            if ($missing !== [] || $cell->secret_collected_at === null) {
                throw new ProblemException(409, 'steps-missing', 'Steps missing', 'Every step must pass, and the key be collected, before the cell can go live.');
            }
            // A new shared cell opens to sign-ups once live; an enterprise cell never does.
            $cell->forceFill(['status' => 'active', 'ready_at' => now(), 'provision_ticket_hash' => null, 'accepts_new_groups' => $cell->kind === 'shared']);
        }
        $cell->save();
        if ($live) {
            $this->edge->put("cell:{$cell->key}", ['cell' => $cell->key, 'group' => (string) $cell->dedicated_group_id, 'origin' => $cell->origin_url]);
            $this->placement->refresh();
            CellReady::dispatch($cell->id, $cell->key, $cell->dedicated_group_id, (bool) $cell->getAttribute('move_group_when_ready'));
        }

        return $this->present($cell, 0);
    }

    /** "fra1" or "za" → "za": every key starts with the country it serves. */
    private static function prefix(string $region): string
    {
        return 'za';
    }

    private static function origin(string $key): string
    {
        return sprintf((string) config('uwh.cells.origin_pattern', 'https://%s.cells.'.config('uwh.platform_domain')), $key);
    }

    private function ticket(Cell $cell): string
    {
        $ticket = 'cpt_'.Str::random(48);
        $cell->forceFill(['provision_ticket_hash' => hash('sha256', $ticket), 'provision_ticket_expires_at' => now()->addHours(self::TICKET_HOURS)])->save();

        return $ticket;
    }

    /** @return array<string, mixed> */
    private function present(Cell $c, int $customers): array
    {
        $done = count(array_filter($c->steps, fn (array $s): bool => $s['status'] === 'done'));

        return ['id' => $c->id, 'key' => $c->key, 'region' => $c->region, 'kind' => $c->kind, 'size' => $c->size, 'status' => $c->status, 'accepts_new_groups' => $c->accepts_new_groups,
            'dedicated_group_id' => $c->dedicated_group_id, 'customers' => $customers, 'origin_url' => $c->origin_url,
            'full_percent' => $c->kind === 'shared' ? (int) min(100, round($customers / CellPlacement::capacity() * 100)) : null,
            'steps' => array_map(fn (string $step): array => ['step' => $step] + (collect($c->steps)->firstWhere('step', $step) ?? ['status' => 'waiting', 'detail' => null, 'at' => null]), Cell::STEPS),
            'progress' => (int) round($done / count(Cell::STEPS) * 100), 'requested_by' => $c->requested_by, 'move_group_when_ready' => (bool) $c->getAttribute('move_group_when_ready'),
            'safeguards_complete' => CellSafeguards::isComplete($c), 'in_country' => CellSafeguards::inCountry($c->region),
            'created_at' => $c->created_at?->toIso8601String(), 'ready_at' => $c->ready_at?->toIso8601String(), 'failed_at' => $c->failed_at?->toIso8601String()];
    }
}
