<?php

declare(strict_types=1);

namespace App\Modules\Approvals\Http\Controllers;

use App\Modules\Approvals\Http\Requests\SetCoverRequest;
use App\Modules\Approvals\Services\CoverSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** "While I'm away, send my approvals to…" (Batch C, ADR-0171). */
final readonly class CoverController
{
    public function __construct(private CoverSettings $covers) {}

    /**
     * My cover (from today on), whom I'm covering for, and colleagues to choose from.
     *
     * @response array{data: array{covers: list<array{id: string, cover_user_id: string, name: string|null, starts_on: string, ends_on: string, note: string|null, active: bool}>, covering: list<array{id: string, user_id: string, name: string|null, starts_on: string, ends_on: string, note: string|null, active: bool}>, is_approver: bool, colleagues: list<array{id: string, name: string}>}}
     */
    public function index(): JsonResponse
    {
        return response()->json(['data' => $this->covers->mine()]);
    }

    /**
     * Sets cover between two dates. What's already waiting for me goes to them too when it starts today.
     *
     * @response 201 array{data: array{id: string, cover_user_id: string, starts_on: string, ends_on: string, note: string|null, handed_over: int}}
     */
    public function store(SetCoverRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->covers->set($request->payload())], 201);
    }

    /** Ends my cover early, or removes one that hasn't started. */
    public function destroy(string $cover): Response
    {
        $this->covers->end($cover);

        return response()->noContent();
    }
}
