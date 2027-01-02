<?php

declare(strict_types=1);

namespace App\Modules\Clients\Http\Controllers;

use App\Modules\Clients\Http\Requests\SaveClientRequest;
use App\Modules\Clients\Models\Client;
use App\Modules\Clients\Services\ClientImport;
use App\Modules\Clients\Services\Clients;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;

/** The group's shared client list. */
final readonly class ClientController
{
    public function __construct(private Clients $clients) {}

    /** @response array{data: list<array{id: string, name: string, emails: list<string>, phones: list<string>, home_company_id: string|null, company_ids: list<string>}>, can_manage: bool} */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'company_id' => ['nullable', 'uuid'], 'archived' => ['sometimes', 'boolean']]);
        $list = $this->clients->list(isset($data['q']) ? (string) $data['q'] : null, isset($data['company_id']) ? (string) $data['company_id'] : null,
            archived: (bool) ($data['archived'] ?? false));

        return response()->json(['data' => $list->map($this->present(...))->values(), 'can_manage' => $this->clients->canManage()]);
    }

    public function store(SaveClientRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->present($this->clients->save(null, $request->toData()))], 201);
    }

    public function update(SaveClientRequest $request, string $client): JsonResponse
    {
        return response()->json(['data' => $this->present($this->clients->save($this->clients->find($client), $request->toData()))]);
    }

    /**
     * Clients from a spreadsheet (CSV). Without `save` it only checks and shows
     * what each row will do; with `save` it adds the good rows.
     *
     * @response array{data: array{rows: list<array<string, mixed>>, new: int, added_to_company: int, errors: int, saved: bool}}
     */
    public function import(Request $request, ClientImport $import): JsonResponse
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'max:2048', 'mimes:csv,txt'],
            'company_id' => ['nullable', 'uuid'],
            'save' => ['sometimes', 'boolean'],
        ]);
        $file = $request->file('file');
        $csv = $file instanceof UploadedFile ? (string) file_get_contents($file->getRealPath()) : '';

        return response()->json(['data' => $import->run($csv, isset($data['company_id']) ? (string) $data['company_id'] : null, (bool) ($data['save'] ?? false))]);
    }

    /** "Remove client": archives it (refused while invoices or jobs are open). */
    public function destroy(string $client): Response
    {
        $this->clients->archive($this->clients->find($client));

        return response()->noContent();
    }

    /** Brings an archived client back. */
    public function restore(string $client): JsonResponse
    {
        return response()->json(['data' => $this->present($this->clients->restore($this->clients->find($client)))]);
    }

    /** @return array{id: string, name: string, emails: list<string>, phones: list<string>, home_company_id: string|null, company_ids: list<string>, shared: bool, last_contact_at: string|null, archived_at: string|null} */
    private function present(Client $client): array
    {
        return ['id' => $client->id, 'name' => $client->name, 'emails' => $client->emails, 'phones' => $client->phones, 'home_company_id' => $client->home_company_id, 'company_ids' => $client->company_ids,
            'shared' => $client->shared, 'last_contact_at' => $client->last_contact_at?->toIso8601String(), 'archived_at' => $client->archived_at?->toIso8601String()];
    }
}
