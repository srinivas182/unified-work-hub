<?php

declare(strict_types=1);

namespace App\Modules\Time\Http\Controllers;

use App\Modules\Time\Services\Timesheets;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Timesheets: my week, grid cells, entries, the timer, sending for approval, the team's week (Sprint 24B). */
final readonly class TimeController
{
    public function __construct(private Timesheets $time) {}

    public function week(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], 'week' => ['nullable', 'date_format:Y-m-d']]);

        return response()->json(['data' => $this->time->week((string) $data['company_id'], isset($data['week']) ? (string) $data['week'] : null)]);
    }

    public function cell(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], 'date' => ['required', 'string'], 'job_id' => ['nullable', 'uuid'],
            'minutes' => ['required', 'integer', 'min:0', 'max:1440']]);

        return response()->json(['data' => $this->time->setCell((string) $data['company_id'], (string) $data['date'], isset($data['job_id']) ? (string) $data['job_id'] : null, (int) $data['minutes'])]);
    }

    public function billable(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], 'week' => ['required', 'date_format:Y-m-d'], 'job_id' => ['nullable', 'uuid'], 'billable' => ['required', 'boolean']]);

        return response()->json(['data' => $this->time->setBillable((string) $data['company_id'], (string) $data['week'], isset($data['job_id']) ? (string) $data['job_id'] : null, (bool) $data['billable'])]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], 'date' => ['required', 'string'], 'job_id' => ['nullable', 'uuid'],
            'minutes' => ['required', 'integer', 'min:1', 'max:1440'], 'note' => ['nullable', 'string', 'max:500'], 'billable' => ['nullable', 'boolean']]);

        return response()->json(['data' => $this->time->add((string) $data['company_id'], (string) $data['date'], isset($data['job_id']) ? (string) $data['job_id'] : null,
            (int) $data['minutes'], isset($data['note']) ? (string) $data['note'] : null, isset($data['billable']) ? (bool) $data['billable'] : null)], 201);
    }

    public function update(Request $request, string $entry): JsonResponse
    {
        $data = $request->validate(['minutes' => ['sometimes', 'integer', 'min:1', 'max:1440'], 'note' => ['sometimes', 'nullable', 'string', 'max:500'], 'billable' => ['sometimes', 'boolean']]);
        $changes = [];
        if (array_key_exists('minutes', $data)) {
            $changes['minutes'] = (int) $data['minutes'];
        }
        if (array_key_exists('note', $data)) {
            $changes['note'] = $data['note'] === null ? null : (string) $data['note'];
        }
        if (array_key_exists('billable', $data)) {
            $changes['billable'] = (bool) $data['billable'];
        }

        return response()->json(['data' => $this->time->update($entry, $changes)]);
    }

    public function destroy(string $entry): JsonResponse
    {
        $this->time->delete($entry);

        return response()->json(null, 204);
    }

    public function running(): JsonResponse
    {
        return response()->json(['data' => $this->time->running()]);
    }

    public function start(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], 'job_id' => ['nullable', 'uuid'], 'note' => ['nullable', 'string', 'max:500']]);

        return response()->json(['data' => $this->time->start((string) $data['company_id'], isset($data['job_id']) ? (string) $data['job_id'] : null, isset($data['note']) ? (string) $data['note'] : null)], 201);
    }

    public function stop(Request $request): JsonResponse
    {
        $data = $request->validate(['ended_at' => ['nullable', 'date'], 'note' => ['nullable', 'string', 'max:500']]);

        return response()->json(['data' => $this->time->stop(isset($data['ended_at']) ? Carbon::parse((string) $data['ended_at']) : null, isset($data['note']) ? (string) $data['note'] : null)]);
    }

    public function submit(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], 'week' => ['required', 'date_format:Y-m-d']]);

        return response()->json(['data' => $this->time->submit((string) $data['company_id'], (string) $data['week'])]);
    }

    public function team(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], 'week' => ['nullable', 'date_format:Y-m-d']]);

        return response()->json(['data' => $this->time->team((string) $data['company_id'], isset($data['week']) ? (string) $data['week'] : null)]);
    }

    public function remind(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], 'week' => ['required', 'date_format:Y-m-d'], 'user_ids' => ['required', 'array', 'max:500'], 'user_ids.*' => ['uuid']]);

        return response()->json(['data' => ['reminded' => $this->time->remind((string) $data['company_id'], (string) $data['week'], array_values(array_map('strval', $data['user_ids'])))]]);
    }

    public function job(string $job): JsonResponse
    {
        return response()->json(['data' => $this->time->forJob($job)]);
    }
}
