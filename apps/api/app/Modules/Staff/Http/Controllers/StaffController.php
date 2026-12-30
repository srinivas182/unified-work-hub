<?php

declare(strict_types=1);

namespace App\Modules\Staff\Http\Controllers;

use App\Modules\Staff\Services\StaffRecords;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Staff records, new starters, invites and leaving (Sprint 25D). */
final readonly class StaffController
{
    private const FIELDS = [
        'full_name' => ['string', 'max:120'],
        'job_title' => ['string', 'max:120'],
        'department' => ['nullable', 'string', 'max:80'],
        'manager_id' => ['nullable', 'uuid'],
        'employment_type' => ['nullable', 'string', 'in:permanent,fixed_term,part_time,contractor'],
        'start_date' => ['date_format:Y-m-d'],
        'work_email' => ['nullable', 'string', 'max:190'],
        'work_phone' => ['nullable', 'string', 'max:20'],
        'first_day_note' => ['nullable', 'string', 'max:500'],
        // Sprint 56C: someone who already uses the hub (joined before their staff record was made).
        'user_id' => ['nullable', 'uuid'],
    ];

    public function __construct(private StaffRecords $staff) {}

    public function index(Request $request): JsonResponse
    {
        $d = $request->validate(['company_id' => ['nullable', 'uuid'], 'q' => ['nullable', 'string', 'max:80'], 'filter' => ['nullable', 'string', 'in:current,joining,leaving,left']]);

        return response()->json(['data' => $this->staff->list(isset($d['company_id']) ? (string) $d['company_id'] : null, isset($d['q']) ? (string) $d['q'] : null, (string) ($d['filter'] ?? 'current'))]);
    }

    public function mine(): JsonResponse
    {
        return response()->json(['data' => $this->staff->mine()]);
    }

    public function show(string $record): JsonResponse
    {
        return response()->json(['data' => $this->staff->show($record)]);
    }

    public function store(Request $request): JsonResponse
    {
        $rules = array_map(fn (array $r): array => $r, self::FIELDS);
        foreach (['full_name', 'job_title', 'start_date'] as $k) {
            $rules[$k] = ['required', ...$rules[$k]];
        }
        /** @var array{company_id: string, full_name: string, job_title: string, start_date: string, checklist_id?: string|null, invite?: bool} $d */
        $d = $request->validate($rules + ['company_id' => ['required', 'uuid'], 'checklist_id' => ['nullable', 'uuid'], 'invite' => ['boolean']]);

        return response()->json(['data' => $this->staff->create($d)], 201);
    }

    public function update(Request $request, string $record): JsonResponse
    {
        $rules = array_map(fn (array $r): array => ['sometimes', ...$r], self::FIELDS);

        return response()->json(['data' => $this->staff->update($record, $request->validate($rules))]);
    }

    public function invite(string $record): JsonResponse
    {
        return response()->json(['data' => $this->staff->invite($record)]);
    }

    public function leaving(Request $request, string $record): JsonResponse
    {
        $d = $request->validate(['end_date' => ['required', 'date_format:Y-m-d'], 'checklist_id' => ['nullable', 'uuid']]);

        return response()->json(['data' => $this->staff->leaving($record, (string) $d['end_date'], isset($d['checklist_id']) ? (string) $d['checklist_id'] : null)]);
    }
}
