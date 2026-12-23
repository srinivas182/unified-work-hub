<?php

declare(strict_types=1);

namespace App\Modules\Desk\Http\Controllers;

use App\Modules\Desk\Models\Ticket;
use App\Modules\Desk\Services\ServiceDesk;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The service desk board, logging tickets, and a ticket becoming a job (Sprint 25A). */
final readonly class DeskController
{
    public function __construct(private ServiceDesk $desk) {}

    public function board(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], 'filter' => ['nullable', 'in:all,mine,unassigned']]);

        return response()->json(['data' => $this->desk->board((string) $data['company_id'], (string) ($data['filter'] ?? 'all'))]);
    }

    public function setup(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid']]);

        return response()->json(['data' => $this->desk->setup((string) $data['company_id'])]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'uuid'], 'title' => ['required', 'string', 'min:2', 'max:200'], 'description' => ['nullable', 'string', 'max:20000'],
            'priority' => ['nullable', Rule::in(['low', 'normal', 'high', 'urgent'])], 'channel' => ['nullable', Rule::in(Ticket::CHANNELS)],
            'requester_name' => ['nullable', 'string', 'max:120'], 'requester_email' => ['nullable', 'email:rfc', 'max:200'], 'requester_phone' => ['nullable', 'string', 'max:30'],
            'client_id' => ['nullable', 'uuid'], 'owner_id' => ['nullable', 'uuid'],
        ]);
        /** @var array{title: string, description?: string|null, priority?: string|null, channel?: string|null, requester_name?: string|null, requester_email?: string|null, requester_phone?: string|null, client_id?: string|null, owner_id?: string|null} $fields */
        $fields = array_diff_key($data, ['company_id' => true]);

        return response()->json(['data' => $this->desk->create((string) $data['company_id'], $fields)], 201);
    }

    public function show(string $job): JsonResponse
    {
        return response()->json(['data' => $this->desk->detail($job)]);
    }

    public function makeJob(Request $request, string $job): JsonResponse
    {
        $data = $request->validate(['title' => ['nullable', 'string', 'max:200'], 'owner_id' => ['nullable', 'uuid']]);

        return response()->json(['data' => $this->desk->makeJob($job, isset($data['title']) ? (string) $data['title'] : null, isset($data['owner_id']) ? (string) $data['owner_id'] : null)], 201);
    }

    public function reply(Request $request, string $job): JsonResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'min:1', 'max:8000']]);

        return response()->json(['data' => $this->desk->reply($job, (string) $data['body'])], 201);
    }
}
