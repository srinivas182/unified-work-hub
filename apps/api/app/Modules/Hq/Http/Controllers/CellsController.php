<?php

declare(strict_types=1);

namespace App\Modules\Hq\Http\Controllers;

use App\Modules\ControlPlane\Contracts\CellFleet;
use App\Modules\ControlPlane\Contracts\GroupMoves;
use App\Modules\ControlPlane\Contracts\Safeguards;
use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Services\Cells\EnterpriseCells;
use App\Modules\Hq\Services\HqAccess;
use App\Modules\Hq\Services\HqAudit;
use App\Support\Http\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** HQ → Cells: every cell, and an enterprise cell in one step (Sprint 47A, ADR-0133). */
final readonly class CellsController
{
    public function __construct(private CellFleet $fleet, private EnterpriseCells $enterprise, private GroupMoves $moves, private HqAudit $audit, private Safeguards $safeguards) {}

    public function index(): JsonResponse
    {
        HqAccess::authorize(self::staff(), HqAccess::CUSTOMERS_VIEW);
        $sizes = (array) config('uwh.cells.sizes');

        return response()->json(['data' => $this->fleet->all(), 'capacity' => $this->fleet->capacity(), 'regions' => config('uwh.cells.regions'),
            'sizes' => array_map(fn (string $k): array => ['key' => $k] + (array) $sizes[$k], array_keys($sizes))]);
    }

    public function store(Request $request): JsonResponse
    {
        $staff = self::staff();
        HqAccess::authorize($staff, HqAccess::CELLS_MANAGE);
        $d = $request->validate(['group_id' => ['nullable', 'uuid'], 'region' => ['required', 'string', 'max:20'], 'size' => ['required', 'string', 'max:10'], 'move_when_ready' => ['sometimes', 'boolean']]);

        return response()->json(['data' => $this->enterprise->request(isset($d['group_id']) ? (string) $d['group_id'] : null, (string) $d['region'], (string) $d['size'], $staff, (bool) ($d['move_when_ready'] ?? false))], 201);
    }

    /** A customer's moves and where it could go (Sprint 47A-2). */
    public function moves(string $group): JsonResponse
    {
        HqAccess::authorize(self::staff(), HqAccess::CUSTOMERS_VIEW);

        return response()->json(['data' => $this->moves->forGroup($group), 'destinations' => $this->moves->destinations($group)]);
    }

    public function move(Request $request, string $group): JsonResponse
    {
        $staff = self::staff();
        HqAccess::authorize($staff, HqAccess::CELLS_MANAGE);
        $d = $request->validate(['to_cell_id' => ['required', 'uuid']]);
        $move = $this->moves->start($group, (string) $d['to_cell_id'], $staff->name);
        $this->audit->record('hq.customer.move_started', 'customer', $group, ['after' => ['to' => $move['to']]], $staff);

        return response()->json(['data' => $move], 201);
    }

    public function retry(string $cell): JsonResponse
    {
        $staff = self::staff();
        HqAccess::authorize($staff, HqAccess::CELLS_MANAGE);

        return response()->json(['data' => $this->enterprise->retry($cell, $staff)]);
    }

    /** What must be true before the cell holds real personal information (Sprint 48A, ADR-0139). */
    public function safeguards(string $cell): JsonResponse
    {
        HqAccess::authorize(self::staff(), HqAccess::CUSTOMERS_VIEW);

        return response()->json(['data' => $this->safeguards->checklist($cell)]);
    }

    public function confirmSafeguard(Request $request, string $cell, string $key): JsonResponse
    {
        $staff = self::staff();
        HqAccess::authorize($staff, HqAccess::CELLS_MANAGE);
        $d = $request->validate(['note' => ['required', 'string', 'min:5', 'max:1000']]);
        $this->safeguards->confirm($cell, $key, (string) $d['note'], $staff->name);
        $this->audit->record('hq.cell.safeguard_confirmed', 'cell', $cell, ['after' => ['key' => $key, 'note' => $d['note']]], $staff);

        return response()->json(['data' => $this->safeguards->checklist($cell)]);
    }

    public function withdrawSafeguard(string $cell, string $key): JsonResponse
    {
        $staff = self::staff();
        HqAccess::authorize($staff, HqAccess::CELLS_MANAGE);
        $this->safeguards->withdraw($cell, $key);
        $this->audit->record('hq.cell.safeguard_withdrawn', 'cell', $cell, ['before' => ['key' => $key]], $staff);

        return response()->json(['data' => $this->safeguards->checklist($cell)]);
    }

    /** Set-up, ready for real information, or live (Sprint 48A). Ready and live need the cell's safeguards. */
    public function stage(Request $request, string $group): JsonResponse
    {
        $staff = self::staff();
        HqAccess::authorize($staff, HqAccess::CELLS_MANAGE);
        $d = $request->validate(['stage' => ['required', 'in:setup,ready,live']]);
        $this->safeguards->setStage($group, (string) $d['stage']);
        $this->audit->record('hq.customer.stage_changed', 'customer', $group, ['after' => ['stage' => $d['stage']]], $staff);

        return response()->json(['data' => ['stage' => $d['stage']]]);
    }

    private static function staff(): HqStaff
    {
        $staff = Auth::guard('hq')->user();

        return $staff instanceof HqStaff ? $staff : throw new ProblemException(401, 'unauthenticated', 'Sign in', 'Please sign in to HQ.');
    }
}
