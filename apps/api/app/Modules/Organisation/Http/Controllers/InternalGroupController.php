<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Http\Controllers;

use App\Modules\Organisation\Contracts\WorkspaceStage;
use App\Modules\Organisation\Models\Group;
use App\Modules\Organisation\Services\GroupStatusService;
use App\Support\Http\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Calls from the control plane (signed, ADR-0015). */
final readonly class InternalGroupController
{
    public function __construct(private GroupStatusService $status, private WorkspaceStage $stages) {}

    /** Pause or restore a workspace. */
    public function status(Request $request, string $group): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:'.Group::STATUS_ACTIVE.','.Group::STATUS_SUSPENDED.','.Group::STATUS_QUARANTINED],
            'reason' => ['nullable', 'string', 'max:500'],
            // Sprint 31C: what the owners are told, in HQ's words.
            'message' => ['nullable', 'string', 'max:2000'],
        ]);
        $reason = isset($data['reason']) && is_string($data['reason']) ? $data['reason'] : null;

        if (! $this->status->set($group, (string) $data['status'], $reason, isset($data['message']) ? (string) $data['message'] : null)) {
            throw new ProblemException(404, 'not-found', 'Not found', 'This group isn’t hosted in this cell.');
        }

        return response()->json(['status' => $data['status']]);
    }

    /** Moves a workspace between setup, ready and live (Sprint 48A, ADR-0139). */
    public function stage(Request $request, string $group): JsonResponse
    {
        $data = $request->validate(['stage' => ['required', 'in:'.implode(',', WorkspaceStage::ALL)]]);
        if (! $this->stages->set($group, (string) $data['stage'])) {
            throw new ProblemException(404, 'not-found', 'Not found', 'This group isn’t hosted in this cell.');
        }

        return response()->json(['stage' => $data['stage']]);
    }
}
