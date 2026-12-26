<?php

declare(strict_types=1);

namespace App\Modules\Hq\Http\Controllers;

use App\Modules\Hq\Models\HqCheckin;
use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Services\HqAccess;
use App\Modules\Hq\Services\Pilot;
use App\Support\Http\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** HQ → Pilot: the board, weekly check-ins and pilot feedback (Sprint 49B, ADR-0142). */
final readonly class PilotController
{
    public function __construct(private Pilot $pilot) {}

    public function index(): JsonResponse
    {
        HqAccess::authorize(self::staff(), HqAccess::CUSTOMERS_VIEW);

        return response()->json(['data' => $this->pilot->board()]);
    }

    public function store(Request $request): JsonResponse
    {
        $staff = self::staff();
        HqAccess::authorize($staff, HqAccess::PILOT_MANAGE);
        $d = $request->validate(['group_id' => ['required', 'uuid'], 'contact' => ['nullable', 'string', 'max:120']]);
        $this->pilot->add((string) $d['group_id'], isset($d['contact']) ? (string) $d['contact'] : null, $staff);

        return response()->json(['data' => $this->pilot->board()], 201);
    }

    public function destroy(string $group): JsonResponse
    {
        $staff = self::staff();
        HqAccess::authorize($staff, HqAccess::PILOT_MANAGE);
        $this->pilot->remove($group, $staff);

        return response()->json(['data' => $this->pilot->board()]);
    }

    public function checkins(string $group): JsonResponse
    {
        HqAccess::authorize(self::staff(), HqAccess::CUSTOMERS_VIEW);

        return response()->json(['data' => $this->pilot->checkins($group)]);
    }

    public function record(Request $request, string $group): JsonResponse
    {
        $staff = self::staff();
        HqAccess::authorize($staff, HqAccess::PILOT_MANAGE);
        $d = $request->validate([
            'held_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:tomorrow'],
            'health' => ['required', Rule::in(HqCheckin::HEALTH)],
            'notes' => ['nullable', 'string', 'max:4000'],
            'actions' => ['nullable', 'array', 'max:20'],
            'actions.*.text' => ['required', 'string', 'min:2', 'max:200'],
            'actions.*.who' => ['nullable', 'string', 'max:80'],
            'actions.*.due' => ['nullable', 'date_format:Y-m-d'],
        ]);
        /** @var list<array{text: string, who?: string|null, due?: string|null}> $actions */
        $actions = array_values((array) ($d['actions'] ?? []));
        $this->pilot->record($group, (string) $d['held_on'], (string) $d['health'], isset($d['notes']) ? (string) $d['notes'] : null, $actions, $staff);

        return response()->json(['data' => $this->pilot->checkins($group)], 201);
    }

    public function tick(Request $request, string $checkin, int $index): JsonResponse
    {
        $staff = self::staff();
        HqAccess::authorize($staff, HqAccess::PILOT_MANAGE);
        $d = $request->validate(['done' => ['required', 'boolean']]);
        $this->pilot->tick($checkin, $index, (bool) $d['done'], $staff);

        return response()->json(['status' => 'saved']);
    }

    private static function staff(): HqStaff
    {
        $staff = Auth::guard('hq')->user();

        return $staff instanceof HqStaff ? $staff : throw new ProblemException(401, 'unauthenticated', 'Sign in', 'Please sign in to HQ.');
    }
}
