<?php

declare(strict_types=1);

namespace App\Modules\Leave\Http\Controllers;

use App\Modules\Leave\Http\Requests\ChangeLastDayRequest;
use App\Modules\Leave\Services\LeaveRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Asking for leave, cancelling it, who's away (Sprint 26B). */
final readonly class LeaveRequestController
{
    public function __construct(private LeaveRequests $requests) {}

    public function index(Request $request): JsonResponse
    {
        $d = $request->validate(['company_id' => ['required', 'uuid'], 'scope' => ['nullable', 'in:mine,team']]);

        return response()->json(['data' => $this->requests->list((string) $d['company_id'], (string) ($d['scope'] ?? 'mine'))]);
    }

    public function store(Request $request): JsonResponse
    {
        $v = $request->validate([
            'staff_record_id' => ['nullable', 'uuid'], 'type_id' => ['required', 'uuid'], 'from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d'],
            'start_half' => ['boolean'], 'end_half' => ['boolean'], 'reason' => ['nullable', 'string', 'max:500'], 'cover_user_id' => ['nullable', 'uuid'], 'hand_over' => ['boolean'],
            'note' => ['nullable', 'file', 'max:8192'],
        ]);
        $note = $request->file('note');
        $d = ['staff_record_id' => isset($v['staff_record_id']) ? (string) $v['staff_record_id'] : null, 'type_id' => (string) $v['type_id'], 'from' => (string) $v['from'],
            'to' => (string) $v['to'], 'start_half' => (bool) ($v['start_half'] ?? false), 'end_half' => (bool) ($v['end_half'] ?? false),
            'reason' => isset($v['reason']) ? (string) $v['reason'] : null, 'cover_user_id' => isset($v['cover_user_id']) ? (string) $v['cover_user_id'] : null,
            'hand_over' => (bool) ($v['hand_over'] ?? false)];

        return response()->json(['data' => $this->requests->ask($d, $note instanceof UploadedFile ? $note : null)], 201);
    }

    public function cancel(string $leave): JsonResponse
    {
        return response()->json(['data' => $this->requests->cancel($leave)]);
    }

    /** Changes the last day of approved leave: shorter at once, longer asks for the extra days. */
    public function changeLastDay(ChangeLastDayRequest $request, string $leave): JsonResponse
    {
        return response()->json(['data' => $this->requests->changeLastDay($leave, (string) $request->validated('to'), (bool) $request->validated('end_half', false))]);
    }

    public function addNote(Request $request, string $leave): JsonResponse
    {
        $request->validate(['note' => ['required', 'file', 'max:8192']]);
        $note = $request->file('note');
        if (! $note instanceof UploadedFile) {
            abort(422);
        }

        return response()->json(['data' => $this->requests->addNote($leave, $note)]);
    }

    public function noteLink(string $leave): JsonResponse
    {
        return response()->json(['data' => ['url' => $this->requests->noteLink($leave)]]);
    }

    public function note(Request $request, string $leave): StreamedResponse
    {
        $file = $this->requests->noteFile((string) $request->attributes->get('uwh.group_id'), $leave);
        abort_if($file === null, 404);

        return $this->requests->disk()->download($file['path'], $file['name'], [
            'Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]);
    }

    public function month(Request $request): JsonResponse
    {
        $d = $request->validate(['company_id' => ['required', 'uuid'], 'month' => ['required', 'date_format:Y-m']]);

        return response()->json(['data' => $this->requests->month((string) $d['company_id'], (string) $d['month'])]);
    }

    public function away(Request $request): JsonResponse
    {
        $d = $request->validate(['company_id' => ['required', 'uuid'], 'from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d']]);

        return response()->json(['data' => $this->requests->away((string) $d['company_id'], (string) $d['from'], (string) $d['to'])]);
    }
}
