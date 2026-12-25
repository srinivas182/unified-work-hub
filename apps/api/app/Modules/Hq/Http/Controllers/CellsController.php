<?php

declare(strict_types=1);

namespace App\Modules\Hq\Http\Controllers;

use App\Modules\ControlPlane\Contracts\CellFleet;
use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Services\Cells\EnterpriseCells;
use App\Modules\Hq\Services\HqAccess;
use App\Support\Http\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** HQ → Cells: every cell, and an enterprise cell in one step (Sprint 47A, ADR-0133). */
final readonly class CellsController
{
    public function __construct(private CellFleet $fleet, private EnterpriseCells $enterprise) {}

    public function index(): JsonResponse
    {
        HqAccess::authorize(self::staff(), HqAccess::CUSTOMERS_VIEW);
        $sizes = (array) config('uwh.cells.sizes');

        return response()->json(['data' => $this->fleet->all(), 'regions' => config('uwh.cells.regions'),
            'sizes' => array_map(fn (string $k): array => ['key' => $k] + (array) $sizes[$k], array_keys($sizes))]);
    }

    public function store(Request $request): JsonResponse
    {
        $staff = self::staff();
        HqAccess::authorize($staff, HqAccess::CELLS_MANAGE);
        $d = $request->validate(['group_id' => ['nullable', 'uuid'], 'region' => ['required', 'string', 'max:20'], 'size' => ['required', 'string', 'max:10']]);

        return response()->json(['data' => $this->enterprise->request(isset($d['group_id']) ? (string) $d['group_id'] : null, (string) $d['region'], (string) $d['size'], $staff)], 201);
    }

    public function retry(string $cell): JsonResponse
    {
        $staff = self::staff();
        HqAccess::authorize($staff, HqAccess::CELLS_MANAGE);

        return response()->json(['data' => $this->enterprise->retry($cell, $staff)]);
    }

    private static function staff(): HqStaff
    {
        $staff = Auth::guard('hq')->user();

        return $staff instanceof HqStaff ? $staff : throw new ProblemException(401, 'unauthenticated', 'Sign in', 'Please sign in to HQ.');
    }
}
