<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Http\Controllers;

use App\Modules\Accounting\Services\Consolidation;
use App\Support\Dates\SaDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The group's consolidated statements (Sprint 35C). Only companies the person can see are included. */
final readonly class ConsolidationController
{
    public function __construct(private Consolidation $consolidation) {}

    /** @response array{data: array<string, mixed>} */
    public function profitAndLoss(Request $request): JsonResponse
    {
        $data = $request->validate(['from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from']]);

        return response()->json(['data' => $this->consolidation->profitAndLoss((string) $data['from'], (string) $data['to'])]);
    }

    /** @response array{data: array<string, mixed>} */
    public function balanceSheet(Request $request): JsonResponse
    {
        $data = $request->validate(['as_at' => ['nullable', 'date_format:Y-m-d']]);

        return response()->json(['data' => $this->consolidation->balanceSheet((string) ($data['as_at'] ?? SaDate::todayImmutable()->toDateString()))]);
    }
}
