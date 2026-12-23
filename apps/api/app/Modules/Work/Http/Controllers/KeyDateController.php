<?php

declare(strict_types=1);

namespace App\Modules\Work\Http\Controllers;

use App\Modules\Work\Services\KeyDates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Key dates on jobs and the list of every date coming up (Sprint 27A). */
final readonly class KeyDateController
{
    public function __construct(private KeyDates $dates) {}

    public function index(string $job): JsonResponse
    {
        return response()->json(['data' => $this->dates->forJob($job)]);
    }

    public function store(Request $request, string $job): JsonResponse
    {
        $d = $request->validate(['label' => ['required', 'string', 'max:160'], 'kind' => ['nullable', 'string', 'max:16'], 'due_on' => ['required', 'string', 'max:10'],
            'remind_days' => ['nullable', 'array', 'max:6'], 'remind_days.*' => ['integer', 'min:0', 'max:120']]);

        return response()->json(['data' => $this->dates->add($job, (string) $d['label'], (string) ($d['kind'] ?? 'other'), (string) $d['due_on'],
            isset($d['remind_days']) ? array_values(array_map('intval', (array) $d['remind_days'])) : null)], 201);
    }

    public function update(Request $request, string $date): JsonResponse
    {
        $d = $request->validate(['label' => ['sometimes', 'string', 'max:160'], 'kind' => ['sometimes', 'string', 'max:16'], 'due_on' => ['sometimes', 'string', 'max:10'],
            'remind_days' => ['sometimes', 'nullable', 'array', 'max:6'], 'remind_days.*' => ['integer', 'min:0', 'max:120'], 'done' => ['sometimes', 'boolean']]);
        if (array_key_exists('remind_days', $d)) {
            $d['remind_days'] = $d['remind_days'] === null ? null : array_values(array_map('intval', (array) $d['remind_days']));
        }

        /** @var array{label?: string, kind?: string, due_on?: string, remind_days?: list<int>|null, done?: bool} $d */
        return response()->json(['data' => $this->dates->change($date, $d)]);
    }

    public function destroy(string $date): Response
    {
        $this->dates->remove($date);

        return response()->noContent();
    }

    /** Every open key date in a period, across the jobs the person can see. */
    public function upcoming(Request $request): JsonResponse
    {
        $d = $request->validate(['company_id' => ['nullable', 'uuid'], 'from' => ['required', 'string', 'max:10'], 'to' => ['required', 'string', 'max:10'], 'mine' => ['nullable', 'boolean']]);

        return response()->json(['data' => $this->dates->upcoming(isset($d['company_id']) ? (string) $d['company_id'] : null, (string) $d['from'], (string) $d['to'], (bool) ($d['mine'] ?? false))]);
    }

    /** SARS deadlines that follow a fixed rule, to add to a job. */
    public function sars(Request $request): JsonResponse
    {
        $d = $request->validate(['from' => ['required', 'string', 'max:10'], 'to' => ['required', 'string', 'max:10']]);

        return response()->json(['data' => $this->dates->sars((string) $d['from'], (string) $d['to'])]);
    }

    /** When a claim prescribes (Prescription Act, s11). */
    public function prescription(Request $request): JsonResponse
    {
        $d = $request->validate(['kind' => ['required', 'string', 'in:debt,bill,state,judgment'], 'from' => ['required', 'string', 'max:10']]);

        return response()->json(['data' => $this->dates->prescription((string) $d['kind'], (string) $d['from'])]);
    }
}
