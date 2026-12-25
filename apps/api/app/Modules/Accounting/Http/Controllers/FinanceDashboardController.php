<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Http\Controllers;

use App\Modules\Accounting\Services\FinanceDashboard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The finance dashboard (Sprint 39A, ADR-0109). */
final readonly class FinanceDashboardController
{
    public function __construct(private FinanceDashboard $dashboard) {}

    public function show(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], 'as_at' => ['sometimes', 'date_format:Y-m-d']]);

        return response()->json(['data' => $this->dashboard->show((string) $data['company_id'], isset($data['as_at']) ? (string) $data['as_at'] : null)]);
    }
}
