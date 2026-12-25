<?php

declare(strict_types=1);

namespace App\Modules\Field\Http\Controllers;

use App\Modules\Field\Services\Board;
use App\Modules\Field\Services\Visits;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** Field service: visits on jobs, the dispatch board and my visits (Sprint 42, ADR-0118). */
final readonly class FieldController
{
    public function __construct(private Visits $visits, private Board $board) {}

    public function forJob(string $job): JsonResponse
    {
        return response()->json(['data' => $this->visits->forJob($job)]);
    }

    public function add(Request $request, string $job): JsonResponse
    {
        return response()->json(['data' => $this->visits->add($job, $request->validate($this->rules(true)))], 201);
    }

    public function update(Request $request, string $visit): JsonResponse
    {
        return response()->json(['data' => $this->visits->update($visit, $request->validate($this->rules(false)))]);
    }

    public function remove(string $visit): Response
    {
        $this->visits->remove($visit);

        return response()->noContent();
    }

    public function step(Request $request, string $visit): JsonResponse
    {
        $d = $request->validate(['step' => ['required', Rule::in(['on_the_way', 'arrived', 'done', 'not_done'])], 'outcome' => ['nullable', 'string', 'max:500'],
            'at' => ['nullable', 'date']]);

        return response()->json(['data' => $this->visits->step($visit, (string) $d['step'], $d['outcome'] ?? null, isset($d['at']) ? (string) $d['at'] : null)]);
    }

    public function board(Request $request): JsonResponse
    {
        $d = $request->validate(['company_id' => ['required', 'uuid'], 'date' => ['nullable', 'date_format:Y-m-d']]);

        return response()->json(['data' => $this->board->day((string) $d['company_id'], (string) ($d['date'] ?? self::today()))]);
    }

    public function routeOrder(Request $request): JsonResponse
    {
        $d = $request->validate(['company_id' => ['required', 'uuid'], 'technician_id' => ['required', 'uuid'], 'date' => ['required', 'date_format:Y-m-d']]);

        return response()->json(['data' => $this->board->routeOrder((string) $d['company_id'], (string) $d['technician_id'], (string) $d['date'])]);
    }

    public function mine(Request $request): JsonResponse
    {
        $d = $request->validate(['date' => ['nullable', 'date_format:Y-m-d']]);

        return response()->json(['data' => $this->visits->mine((string) ($d['date'] ?? self::today()))]);
    }

    private static function today(): string
    {
        return Carbon::now(Visits::TZ)->toDateString();
    }

    /** @return array<string, list<mixed>> */
    private function rules(bool $adding): array
    {
        return [
            'technician_id' => ['sometimes', 'nullable', 'uuid'],
            'starts_at' => ['sometimes', 'nullable', 'date'],
            'minutes' => ['sometimes', 'integer', 'min:15', 'max:720'],
            'address' => ['sometimes', 'nullable', 'string', 'max:200'],
            'area' => ['sometimes', 'nullable', 'string', 'max:80'],
            'contact_name' => ['sometimes', 'nullable', 'string', 'max:120'],
            'contact_phone' => ['sometimes', 'nullable', 'string', 'max:30', 'regex:/^[+0-9 ()-]{6,30}$/'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }
}
