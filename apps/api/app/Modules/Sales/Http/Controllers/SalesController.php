<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http\Controllers;

use App\Modules\Sales\Services\Deals;
use App\Modules\Sales\Services\Pipeline;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The sales board: stages, deals, won and lost (Sprint 21C, ADR-0045). */
final readonly class SalesController
{
    public function __construct(private Deals $deals, private Pipeline $pipeline) {}

    /**
     * The sales board for a company.
     *
     * Stages in order with their deals, count, total and weighted total
     * (value × chance of winning), and a summary: open value, forecast,
     * stuck deals and value won in the last 30 days. Money in minor units.
     *
     * @response array{data: array<string, mixed>}
     */
    public function board(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], 'owner_id' => ['nullable', 'uuid'], 'closed' => ['sometimes', 'boolean']]);

        return response()->json(['data' => $this->deals->board((string) $data['company_id'], isset($data['owner_id']) ? (string) $data['owner_id'] : null, (bool) ($data['closed'] ?? false))]);
    }

    /** Change the open stages (in order), with each stage's chance, "stuck after" and follow-up days. */
    public function stages(Request $request): JsonResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'uuid'],
            'stages' => ['required', 'array', 'min:1', 'max:12'],
            'stages.*.id' => ['nullable', 'uuid'],
            'stages.*.name' => ['required', 'string', 'min:2', 'max:60'],
            'stages.*.probability' => ['required', 'integer', 'min:0', 'max:100'],
            'stages.*.stuck_after_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'stages.*.remind_after_days' => ['nullable', 'integer', 'min:1', 'max:365'],
        ]);
        $stages = [];
        foreach ((array) $data['stages'] as $s) {
            $s = (array) $s;
            $stages[] = [
                'id' => isset($s['id']) ? (string) $s['id'] : null, 'name' => trim((string) $s['name']), 'probability' => (int) $s['probability'],
                'stuck_after_days' => isset($s['stuck_after_days']) ? (int) $s['stuck_after_days'] : null,
                'remind_after_days' => isset($s['remind_after_days']) ? (int) $s['remind_after_days'] : null,
            ];
        }

        return response()->json(['data' => $this->pipeline->save((string) $data['company_id'], $stages)->map(fn ($s): array => Pipeline::present($s))->values()]);
    }

    /** Add a deal (to the first stage unless another is chosen). */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'uuid'],
            'title' => ['required', 'string', 'min:2', 'max:160'],
            'value_minor' => ['sometimes', 'integer', 'min:0', 'max:100000000000'],
            'client_id' => ['nullable', 'uuid'],
            'owner_id' => ['nullable', 'uuid'],
            'expected_close_on' => ['nullable', 'date'],
            'stage_id' => ['nullable', 'uuid'],
        ]);

        return response()->json(['data' => $this->deals->create((string) $data['company_id'], [
            'title' => trim(strip_tags((string) $data['title'])), 'value_minor' => (int) ($data['value_minor'] ?? 0),
            'client_id' => isset($data['client_id']) ? (string) $data['client_id'] : null, 'owner_id' => isset($data['owner_id']) ? (string) $data['owner_id'] : null,
            'expected_close_on' => isset($data['expected_close_on']) ? (string) $data['expected_close_on'] : null, 'stage_id' => isset($data['stage_id']) ? (string) $data['stage_id'] : null,
        ])], 201);
    }

    /** Move a deal or change it (only the fields sent change). Moving to Won or Lost closes it. */
    public function update(Request $request, string $deal): JsonResponse
    {
        $data = $request->validate([
            'stage_id' => ['sometimes', 'uuid'],
            'title' => ['sometimes', 'string', 'min:2', 'max:160'],
            'value_minor' => ['sometimes', 'integer', 'min:0', 'max:100000000000'],
            'client_id' => ['sometimes', 'nullable', 'uuid'],
            'owner_id' => ['sometimes', 'nullable', 'uuid'],
            'expected_close_on' => ['sometimes', 'nullable', 'date'],
            'position' => ['sometimes', 'integer', 'min:0', 'max:100000'],
        ]);
        $text = fn (string $key): ?string => isset($data[$key]) ? trim(strip_tags((string) $data[$key])) : null;
        $changes = [];
        if (isset($data['stage_id'])) {
            $changes['stage_id'] = (string) $data['stage_id'];
        }
        if (isset($data['title'])) {
            $changes['title'] = (string) $text('title');
        }
        if (isset($data['value_minor'])) {
            $changes['value_minor'] = (int) $data['value_minor'];
        }
        if (isset($data['position'])) {
            $changes['position'] = (int) $data['position'];
        }
        foreach (['client_id', 'owner_id', 'expected_close_on'] as $key) {
            if (array_key_exists($key, $data)) {
                $changes[$key] = $text($key);
            }
        }

        return response()->json(['data' => $this->deals->update($deal, $changes)]);
    }

    public function won(string $deal): JsonResponse
    {
        return response()->json(['data' => $this->deals->close($deal, true, null)]);
    }

    public function lost(Request $request, string $deal): JsonResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:200']]);

        return response()->json(['data' => $this->deals->close($deal, false, isset($data['reason']) ? trim(strip_tags((string) $data['reason'])) : null)]);
    }

    public function destroy(string $deal): Response
    {
        $this->deals->delete($deal);

        return response()->noContent();
    }
}
