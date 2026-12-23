<?php

declare(strict_types=1);

namespace App\Modules\Time\Http\Controllers;

use App\Modules\Time\Services\Costing;
use App\Modules\Time\Services\Rates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Cost against budget, budgets, rates and billing hours (Sprint 24C). */
final readonly class CostController
{
    public function __construct(private Costing $costing, private Rates $rates) {}

    public function show(string $job): JsonResponse
    {
        return response()->json(['data' => $this->costing->cost($job)]);
    }

    public function states(Request $request): JsonResponse
    {
        $data = $request->validate(['job_ids' => ['required', 'array', 'max:100'], 'job_ids.*' => ['uuid']]);

        return response()->json(['data' => $this->costing->states(array_values(array_map('strval', $data['job_ids'])))]);
    }

    public function budget(Request $request, string $job): JsonResponse
    {
        $data = $request->validate(['budget_minor' => ['nullable', 'integer', 'min:0', 'max:100000000000'], 'budget_minutes' => ['nullable', 'integer', 'min:0', 'max:6000000'],
            'alert_percent' => ['nullable', 'integer']]);

        return response()->json(['data' => $this->costing->setBudget($job, isset($data['budget_minor']) ? (int) $data['budget_minor'] : null,
            isset($data['budget_minutes']) ? (int) $data['budget_minutes'] : null, (int) ($data['alert_percent'] ?? 80))]);
    }

    public function invoice(Request $request, string $job): JsonResponse
    {
        $data = $request->validate(['up_to' => ['nullable', 'date_format:Y-m-d']]);

        return response()->json(['data' => $this->costing->invoice($job, isset($data['up_to']) ? (string) $data['up_to'] : null)], 201);
    }

    /** How the job is billed: by the hour, a fixed fee or a monthly retainer (Sprint 27A). */
    public function billing(Request $request, string $job): JsonResponse
    {
        $data = $request->validate(['billing' => ['required', 'string'], 'fee_minor' => ['nullable', 'integer', 'min:1', 'max:100000000000']]);

        return response()->json(['data' => $this->costing->setBilling($job, (string) $data['billing'], isset($data['fee_minor']) ? (int) $data['fee_minor'] : null)]);
    }

    /** Bill this job in one step, the way it's billed. */
    public function bill(string $job): JsonResponse
    {
        return response()->json(['data' => $this->costing->bill($job)], 201);
    }

    public function rates(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid']]);

        return response()->json(['data' => $this->rates->list((string) $data['company_id'])]);
    }

    public function saveRate(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], 'user_id' => ['nullable', 'uuid'],
            'cost_rate_minor' => ['nullable', 'integer', 'min:0', 'max:100000000'], 'bill_rate_minor' => ['nullable', 'integer', 'min:0', 'max:100000000']]);

        return response()->json(['data' => $this->rates->save((string) $data['company_id'], isset($data['user_id']) ? (string) $data['user_id'] : null,
            isset($data['cost_rate_minor']) ? (int) $data['cost_rate_minor'] : null, isset($data['bill_rate_minor']) ? (int) $data['bill_rate_minor'] : null)]);
    }
}
