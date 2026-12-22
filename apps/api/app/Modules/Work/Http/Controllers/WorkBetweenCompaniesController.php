<?php

declare(strict_types=1);

namespace App\Modules\Work\Http\Controllers;

use App\Modules\Work\Services\JobReader;
use App\Modules\Work\Services\WorkBetweenCompanies;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Linked jobs, work orders to other companies and moving a job (ADR-0031). */
final readonly class WorkBetweenCompaniesController
{
    public function __construct(private WorkBetweenCompanies $work, private JobReader $reader) {}

    public function links(string $job): JsonResponse
    {
        return response()->json(['data' => $this->work->links($this->reader->find($job))]);
    }

    public function order(Request $request, string $job): JsonResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'uuid'],
            'title' => ['required', 'string', 'max:200'],
            'details' => ['nullable', 'string', 'max:10000'],
            'due_at' => ['nullable', 'date'],
            'priority' => ['nullable', 'in:low,normal,high,urgent'],
        ]);
        $order = $this->work->order(
            $this->reader->find($job),
            (string) $data['company_id'],
            (string) $data['title'],
            isset($data['details']) ? (string) $data['details'] : null,
            isset($data['due_at']) ? Carbon::parse((string) $data['due_at']) : null,
            (string) ($data['priority'] ?? 'normal'),
        );

        return response()->json(['data' => ['id' => $order->id, 'reference' => $order->reference, 'company_id' => $order->company_id]], 201);
    }

    public function transfer(Request $request, string $job): JsonResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'uuid'],
            'owner_id' => ['nullable', 'uuid'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);
        $moved = $this->work->transfer($this->reader->find($job), (string) $data['company_id'], isset($data['owner_id']) ? (string) $data['owner_id'] : null, (string) $data['reason']);

        return response()->json(['data' => ['id' => $moved->id, 'reference' => $moved->reference, 'company_id' => $moved->company_id]]);
    }
}
