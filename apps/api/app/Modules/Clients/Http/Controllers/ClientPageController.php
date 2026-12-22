<?php

declare(strict_types=1);

namespace App\Modules\Clients\Http\Controllers;

use App\Modules\Clients\Services\ClientProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

/** One page per client: people, timeline and quick logging (Sprint 21B). */
final readonly class ClientPageController
{
    public function __construct(private ClientProfile $profile) {}

    /**
     * A client's page.
     *
     * The client, the people there, and one timeline of emails, WhatsApps,
     * jobs, notes, calls, visits and meetings (newest first), with counts.
     *
     * @response array{data: array{client: array<string, mixed>, contacts: list<array<string, mixed>>, timeline: list<array<string, mixed>>, stats: array{open_jobs: int, jobs: int, open_conversations: int, last_contact_at: string|null}, can_manage: bool}}
     */
    public function show(string $client): JsonResponse
    {
        return response()->json(['data' => $this->profile->show($client)]);
    }

    /** Log a note, call, visit or meeting. */
    public function log(Request $request, string $client): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['required', 'in:note,call,visit,meeting'],
            'body' => ['required', 'string', 'min:2', 'max:5000'],
            'happened_at' => ['nullable', 'date', 'before_or_equal:now'],
        ]);

        return response()->json(['data' => $this->profile->log($client, (string) $data['kind'], trim(strip_tags((string) $data['body'])),
            isset($data['happened_at']) ? Carbon::parse((string) $data['happened_at']) : null)], 201);
    }

    public function removeActivity(string $client, string $activity): Response
    {
        $this->profile->removeActivity($client, $activity);

        return response()->noContent();
    }

    /** Add a person at the client. */
    public function storeContact(Request $request, string $client): JsonResponse
    {
        return response()->json(['data' => $this->profile->saveContact($client, null, $this->contact($request))], 201);
    }

    /** Change a person at the client. */
    public function updateContact(Request $request, string $client, string $contact): JsonResponse
    {
        return response()->json(['data' => $this->profile->saveContact($client, $contact, $this->contact($request))]);
    }

    public function destroyContact(string $client, string $contact): Response
    {
        $this->profile->removeContact($client, $contact);

        return response()->noContent();
    }

    /** @return array{name: string, role: string|null, email: string|null, phone: string|null, is_primary: bool} */
    private function contact(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'role' => ['nullable', 'string', 'max:80'],
            'email' => ['nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[+\d\s()-]{9,30}$/'],
            'is_primary' => ['sometimes', 'boolean'],
        ]);

        return [
            'name' => trim((string) $data['name']),
            'role' => isset($data['role']) ? trim((string) $data['role']) : null,
            'email' => isset($data['email']) ? (string) $data['email'] : null,
            'phone' => isset($data['phone']) ? (string) $data['phone'] : null,
            'is_primary' => (bool) ($data['is_primary'] ?? false),
        ];
    }
}
