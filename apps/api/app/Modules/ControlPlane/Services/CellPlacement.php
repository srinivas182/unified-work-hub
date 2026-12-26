<?php

declare(strict_types=1);

namespace App\Modules\ControlPlane\Services;

use App\Modules\ControlPlane\Contracts\EdgeRoutePublisher;
use App\Modules\ControlPlane\Models\Cell;
use App\Modules\ControlPlane\Models\DirectoryGroup;
use Illuminate\Support\Facades\DB;

/**
 * Where new sign-ups go (Sprint 47A-3, ADR-0135). Each shared cell is built
 * for a number of workspaces (`uwh.cells.capacity_groups`, 2,000 in the
 * 100,000-group design: 50 cells). A cell closes to new sign-ups when it is
 * 90% full; new sign-ups go to the open shared cell with the most room, which
 * the edge reads from Workers KV ("signup:cell").
 */
final readonly class CellPlacement
{
    public function __construct(private EdgeRoutePublisher $edge) {}

    /** Sign-ups only to safeguarded cells: set by HQ at launch (Sprint 52), or by the server file. */
    public static function safeguardsRequired(): bool
    {
        return (bool) config('uwh.cells.require_safeguards', false) || DB::table('cp_settings')->where('key', 'require_safeguards')->value('value') === '1';
    }

    public static function capacity(): int
    {
        return max(1, (int) config('uwh.cells.capacity_groups', 2000));
    }

    /** Closes full cells and publishes where the next sign-up goes. @return string|null the chosen cell's key */
    public function refresh(): ?string
    {
        $capacity = self::capacity();
        $closeAt = (int) floor($capacity * (float) config('uwh.cells.close_at', 0.9));
        $counts = DirectoryGroup::query()->selectRaw('cell_id, count(*) as n')->groupBy('cell_id')->pluck('n', 'cell_id');
        $best = null;
        $bestRoom = 0;
        foreach (Cell::query()->where('kind', 'shared')->where('status', 'active')->orderBy('key')->get() as $cell) {
            $n = (int) ($counts[$cell->id] ?? 0);
            if ($cell->accepts_new_groups && $n >= $closeAt) {
                $cell->forceFill(['accepts_new_groups' => false])->save();
            }
            $room = $capacity - $n;
            // Sprint 48A: once real sign-ups open, only cells with every hosting safeguard confirmed take them.
            if (self::safeguardsRequired() && ! CellSafeguards::isComplete($cell)) {
                continue;
            }
            if ($cell->accepts_new_groups && $room > $bestRoom) {
                [$best, $bestRoom] = [$cell, $room];
            }
        }
        if ($best !== null) {
            $this->edge->put('signup:cell', ['cell' => $best->key, 'group' => '', 'origin' => $best->origin_url]);
        }

        return $best?->key;
    }

    /**
     * How full the shared cells are, for HQ.
     *
     * @return array{capacity: int, open: int, room: int, fullest_open_percent: int, warn: bool}
     */
    public function summary(): array
    {
        $capacity = self::capacity();
        $counts = DirectoryGroup::query()->selectRaw('cell_id, count(*) as n')->groupBy('cell_id')->pluck('n', 'cell_id');
        $open = Cell::query()->where('kind', 'shared')->where('status', 'active')->where('accepts_new_groups', true)->get();
        $room = $open->sum(fn (Cell $c): int => max(0, $capacity - (int) ($counts[$c->id] ?? 0)));
        $percent = (int) $open->map(fn (Cell $c): float => (int) ($counts[$c->id] ?? 0) / $capacity * 100)->min();

        // Warn when the open cells have room for fewer than 10% of one cell's workspaces, or none are open.
        return ['capacity' => $capacity, 'open' => $open->count(), 'room' => $room, 'fullest_open_percent' => $percent, 'warn' => $open->isEmpty() || $room < $capacity * 0.1 * max(1, $open->count())];
    }
}
