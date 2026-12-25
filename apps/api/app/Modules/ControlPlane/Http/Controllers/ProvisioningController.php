<?php

declare(strict_types=1);

namespace App\Modules\ControlPlane\Http\Controllers;

use App\Modules\ControlPlane\Models\Cell;
use App\Modules\ControlPlane\Services\CellProvisioning;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The provisioning pipeline's calls (Sprint 47A, ADR-0133): report a step,
 * collect the cell's key once. Authorised by the cell's short-lived ticket.
 */
final readonly class ProvisioningController
{
    public function __construct(private CellProvisioning $cells) {}

    /** @unauthenticated */
    public function step(Request $request, string $cell): JsonResponse
    {
        $found = $this->cells->cellForTicket($cell, (string) $request->bearerToken());
        $d = $request->validate(['step' => ['required', Rule::in(Cell::STEPS)], 'status' => ['required', Rule::in(['running', 'done', 'failed'])], 'detail' => ['nullable', 'string', 'max:2000']]);

        return response()->json(['data' => $this->cells->report($found, (string) $d['step'], (string) $d['status'], isset($d['detail']) ? (string) $d['detail'] : null)]);
    }

    /** @unauthenticated */
    public function secret(Request $request, string $cell): JsonResponse
    {
        $found = $this->cells->cellForTicket($cell, (string) $request->bearerToken());

        return response()->json(['data' => ['key' => $found->key, 'signing_key' => $this->cells->collectSecret($found)]])->header('Cache-Control', 'no-store');
    }
}
