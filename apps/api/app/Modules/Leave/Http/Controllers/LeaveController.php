<?php

declare(strict_types=1);

namespace App\Modules\Leave\Http\Controllers;

use App\Modules\Leave\Services\LeaveDesk;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Leave types, balances and the working week (Sprint 26A). */
final readonly class LeaveController
{
    public function __construct(private LeaveDesk $leave) {}

    public function mine(Request $request): JsonResponse
    {
        $d = $request->validate(['company_id' => ['nullable', 'uuid']]);

        return response()->json(['data' => $this->leave->mine(isset($d['company_id']) ? (string) $d['company_id'] : null)]);
    }

    public function team(Request $request): JsonResponse
    {
        $d = $request->validate(['company_id' => ['required', 'uuid']]);

        return response()->json(['data' => $this->leave->team((string) $d['company_id'])]);
    }

    public function settings(Request $request): JsonResponse
    {
        $d = $request->validate(['company_id' => ['required', 'uuid']]);

        return response()->json(['data' => $this->leave->settings((string) $d['company_id'])]);
    }

    public function workDays(Request $request): JsonResponse
    {
        $d = $request->validate(['company_id' => ['required', 'uuid'], 'work_days' => ['required', 'array', 'min:1', 'max:7'], 'work_days.*' => ['integer', 'between:1,7']]);

        return response()->json(['data' => $this->leave->saveWorkDays((string) $d['company_id'], array_values(array_map('intval', (array) $d['work_days'])))]);
    }

    public function maxAway(Request $request): JsonResponse
    {
        $d = $request->validate(['company_id' => ['required', 'uuid'], 'max_away' => ['nullable', 'integer', 'between:1,500']]);

        return response()->json(['data' => $this->leave->saveMaxAway((string) $d['company_id'], isset($d['max_away']) ? (int) $d['max_away'] : null)]);
    }

    public function storeType(Request $request): JsonResponse
    {
        $d = $request->validate(['company_id' => ['required', 'uuid']] + self::typeRules());

        return response()->json(['data' => $this->leave->saveType(null, (string) $d['company_id'], $d)], 201);
    }

    public function updateType(Request $request, string $type): JsonResponse
    {
        return response()->json(['data' => $this->leave->saveType($type, '', $request->validate(self::typeRules()))]);
    }

    public function addClosedDay(Request $request): JsonResponse
    {
        $d = $request->validate(['company_id' => ['required', 'uuid'], 'date' => ['required', 'date_format:Y-m-d'], 'name' => ['required', 'string', 'min:2', 'max:80']]);

        return response()->json(['data' => $this->leave->addClosedDay((string) $d['company_id'], (string) $d['date'], (string) $d['name'])], 201);
    }

    public function removeClosedDay(string $day): JsonResponse
    {
        return response()->json(['data' => $this->leave->removeClosedDay($day)]);
    }

    public function count(Request $request): JsonResponse
    {
        $d = $request->validate(['staff_record_id' => ['nullable', 'uuid'], 'type_id' => ['required', 'uuid'], 'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d'], 'start_half' => ['boolean'], 'end_half' => ['boolean']]);

        return response()->json(['data' => $this->leave->count(isset($d['staff_record_id']) ? (string) $d['staff_record_id'] : null, (string) $d['type_id'],
            (string) $d['from'], (string) $d['to'], (bool) ($d['start_half'] ?? false), (bool) ($d['end_half'] ?? false))]);
    }

    public function adjust(Request $request, string $record): JsonResponse
    {
        $d = $request->validate(['type_id' => ['required', 'uuid'], 'days' => ['required', 'numeric', 'between:-365,365'], 'reason' => ['required', 'string', 'min:3', 'max:200']]);

        return response()->json(['data' => $this->leave->adjust($record, (string) $d['type_id'], (float) $d['days'], (string) $d['reason'])]);
    }

    public function personWorkDays(Request $request, string $record): JsonResponse
    {
        $d = $request->validate(['work_days' => ['required', 'array', 'min:1', 'max:7'], 'work_days.*' => ['integer', 'between:1,7']]);

        return response()->json(['data' => $this->leave->savePersonWorkDays($record, array_values(array_map('intval', (array) $d['work_days'])))]);
    }

    /** @return array<string, list<string>> */
    private static function typeRules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'min:2', 'max:60'],
            'color' => ['sometimes', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'paid' => ['sometimes', 'boolean'],
            'active' => ['sometimes', 'boolean'],
            'days_per_cycle' => ['sometimes', 'nullable', 'numeric', 'between:0.5,365'],
            'weeks_per_cycle' => ['sometimes', 'nullable', 'numeric', 'between:0.5,52'],
            'accrual' => ['sometimes', 'in:upfront,monthly'],
            'carry_over' => ['sometimes', 'boolean'],
            'carry_max' => ['sometimes', 'nullable', 'numeric', 'between:0,365'],
            'carry_months' => ['sometimes', 'integer', 'between:1,24'],
            'note_after_days' => ['sometimes', 'nullable', 'integer', 'between:1,30'],
        ];
    }
}
