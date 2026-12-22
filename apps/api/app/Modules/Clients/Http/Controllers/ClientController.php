<?php

declare(strict_types=1);

namespace App\Modules\Clients\Http\Controllers;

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
        $data = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'company_id' => ['nullable', 'uuid']]);
        $list = $this->clients->list(isset($data['q']) ? (string) $data['q'] : null, isset($data['company_id']) ? (string) $data['company_id'] : null);

        return response()->json(['data' => $list->map($this->present(...))->values(), 'can_manage' => $this->clients->canManage()]);
    }

    public function store(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->present($this->clients->save(null, $this->input($request)))], 201);
    }

    public function update(Request $request, string $client): JsonResponse
    {
        return response()->json(['data' => $this->present($this->clients->save($this->clients->find($client), $this->input($request)))]);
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

    public function destroy(string $client): Response
    {
        $this->clients->delete($this->clients->find($client));

        return response()->noContent();
    }

    /** @return array{name: string, emails: list<mixed>, phones: list<mixed>, home_company_id: string|null, company_ids: list<string>, shared?: bool} */
    private function input(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'emails' => ['nullable', 'array', 'max:10'],
            'emails.*' => ['string', 'email', 'max:190'],
            'phones' => ['nullable', 'array', 'max:10'],
            'phones.*' => ['string', 'max:30', 'regex:/^[+\d\s()-]{9,30}$/'],
            'home_company_id' => ['nullable', 'uuid'],
            'company_ids' => ['nullable', 'array', 'max:50'],
            'company_ids.*' => ['uuid'],
            'shared' => ['sometimes', 'boolean'],
        ]);

        return [
            'name' => (string) $data['name'],
            'emails' => array_values((array) ($data['emails'] ?? [])),
            'phones' => array_values((array) ($data['phones'] ?? [])),
            'home_company_id' => isset($data['home_company_id']) ? (string) $data['home_company_id'] : null,
            'company_ids' => array_values(array_map(strval(...), (array) ($data['company_ids'] ?? []))),
        ] + (array_key_exists('shared', $data) ? ['shared' => (bool) $data['shared']] : []);
    }

    /** @return array{id: string, name: string, emails: list<string>, phones: list<string>, home_company_id: string|null, company_ids: list<string>, shared: bool, last_contact_at: string|null} */
    private function present(Client $client): array
    {
        return ['id' => $client->id, 'name' => $client->name, 'emails' => $client->emails, 'phones' => $client->phones, 'home_company_id' => $client->home_company_id, 'company_ids' => $client->company_ids,
            'shared' => $client->shared, 'last_contact_at' => $client->last_contact_at?->toIso8601String()];
    }
}
