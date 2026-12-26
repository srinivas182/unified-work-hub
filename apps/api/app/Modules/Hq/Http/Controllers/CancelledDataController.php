<?php

declare(strict_types=1);

namespace App\Modules\Hq\Http\Controllers;

use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Services\CancelledData;
use App\Modules\Hq\Services\HqAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** HQ's switch for deleting cancelled workspaces after 90 days, and the list of dates (Sprint 53I, ADR-0149). */
final readonly class CancelledDataController
{
    public function __construct(private CancelledData $data) {}

    /** @response array{data: array{on: bool, days: int, changed_at: string|null, workspaces: list<array{group_id: string, name: string|null, cancelled_on: string|null, deletes_on: string|null, warned_on: string|null, final_on: string|null, deleted_at: string|null, state: string}>}} */
    public function show(): JsonResponse
    {
        $this->authorize();

        return response()->json(['data' => $this->data->state()]);
    }

    /** @response array{data: array{on: bool, days: int, changed_at: string|null, workspaces: list<array<string, mixed>>}} */
    public function update(Request $request): JsonResponse
    {
        $staff = $this->authorize();
        $data = $request->validate(['on' => ['required', 'boolean']]);
        $this->data->setEnabled((bool) $data['on'], $staff);

        return response()->json(['data' => $this->data->state()]);
    }

    private function authorize(): HqStaff
    {
        $staff = Auth::guard('hq')->user();
        $staff = $staff instanceof HqStaff ? $staff : throw new \LogicException('HQ staff expected.');
        HqAccess::authorize($staff, HqAccess::PLATFORM_MANAGE);

        return $staff;
    }
}
