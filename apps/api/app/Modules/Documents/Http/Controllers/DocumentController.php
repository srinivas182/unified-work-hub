<?php

declare(strict_types=1);

namespace App\Modules\Documents\Http\Controllers;

use App\Modules\Documents\Http\Presenters\DocumentPresenter;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Services\DocumentAccess;
use App\Modules\Documents\Services\Documents;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Documents on jobs and sending them for signing. */
final readonly class DocumentController
{
    public function __construct(private Documents $documents, private DocumentAccess $access, private DocumentPresenter $presenter) {}

    /** @response array{data: list<array<string, mixed>>} */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['job_id' => ['nullable', 'uuid'], 'company_id' => ['nullable', 'uuid']]);

        return response()->json(['data' => $this->documents->list($data['job_id'] ?? null, $data['company_id'] ?? null)
            ->map(fn (Document $d): array => $this->presenter->document($d))->values()->all()]);
    }

    /**
     * Make a document from a template. `fields` fills merge fields such as
     * {{client.name}}; company, date and job details are filled for you.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'template_id' => ['required', 'uuid'],
            'company_id' => ['nullable', 'uuid'],
            'job_id' => ['nullable', 'uuid'],
            'title' => ['nullable', 'string', 'max:200'],
            'fields' => ['nullable', 'array', 'max:50'],
            'fields.*' => ['nullable', 'string', 'max:2000'],
        ]);
        $fields = array_filter(array_map(fn ($v): string => (string) $v, $data['fields'] ?? []), fn (string $k): bool => preg_match('/^[a-z][a-z0-9_.]{0,60}$/i', $k) === 1, ARRAY_FILTER_USE_KEY);
        $document = $this->documents->fromTemplate($data['template_id'], $data['company_id'] ?? null, $data['job_id'] ?? null, $data['title'] ?? null, $fields);

        return response()->json(['data' => $this->presenter->document($document->load('signers'))], 201);
    }

    /** Upload a PDF to sign (it's kept exactly as uploaded). */
    public function upload(Request $request): JsonResponse
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'mimetypes:application/pdf', 'max:10240'],
            'title' => ['required', 'string', 'max:200'],
            'company_id' => ['nullable', 'uuid'],
            'job_id' => ['nullable', 'uuid'],
        ]);
        $document = $this->documents->upload($request->file('file'), $data['company_id'] ?? null, $data['job_id'] ?? null, $data['title']);

        return response()->json(['data' => $this->presenter->document($document->load('signers'))], 201);
    }

    /** @response array{data: array<string, mixed>} */
    public function show(string $document): JsonResponse
    {
        return response()->json(['data' => $this->presenter->document($this->access->document($document)->load('signers'), true)]);
    }

    /**
     * Send for signing. Each signer gets a personal link by email and
     * confirms with a one-time code.
     */
    public function send(Request $request, string $document): JsonResponse
    {
        $data = $request->validate([
            'signers' => ['required', 'array', 'min:1', 'max:10'],
            'signers.*.name' => ['required', 'string', 'max:120'],
            'signers.*.email' => ['required', 'email:rfc', 'max:254', 'distinct:ignore_case'],
            'message' => ['nullable', 'string', 'max:1000'],
        ]);
        $signers = array_values(array_map(fn (array $s): array => ['name' => (string) $s['name'], 'email' => (string) $s['email']], $data['signers']));
        $model = $this->documents->send($this->access->document($document), $signers, $data['message'] ?? null);

        return response()->json(['data' => $this->presenter->document($model->load('signers'))]);
    }

    /** Everyone signed but the signed copy wasn't made: try again. */
    public function finishAgain(string $document): JsonResponse
    {
        return response()->json(['data' => $this->presenter->document($this->documents->finishAgain($this->access->document($document))->load('signers'))]);
    }

    public function void(string $document): JsonResponse
    {
        return response()->json(['data' => $this->presenter->document($this->documents->void($this->access->document($document))->load('signers'))]);
    }

    /**
     * A 5-minute link to the `original`, the `signed` copy or the `certificate`.
     *
     * @response array{url: string}
     */
    public function link(Request $request, string $document): JsonResponse
    {
        $which = $request->validate(['which' => ['required', 'in:original,signed,certificate']])['which'];

        return response()->json(['url' => $this->documents->link($this->access->document($document), $which)]);
    }

    /** Signed download (the signature is the permission). */
    public function file(Request $request, string $document, TenantContextManager $tenancy, Organisations $organisations): StreamedResponse
    {
        $which = (string) $request->query('which', 'original');
        $model = $tenancy->run(new TenantContext((string) $request->attributes->get('uwh.group_id'), $organisations->companyIds()),
            static fn (): ?Document => Document::query()->find($document)) ?? throw new ProblemException(404, 'not-found', 'Not found', 'This file is no longer available.');
        $path = match ($which) {
            'signed' => $model->signed_path,
            'certificate' => $model->certificate_path,
            default => $model->file_path,
        } ?? throw new ProblemException(404, 'not-found', 'Not found', 'This file is no longer available.');
        $name = trim((string) preg_replace('/[^\pL\pN ._-]+/u', '', $model->title)) ?: 'document';

        return Documents::disk()->download($path, "{$name}".($which === 'original' ? '' : " ({$which})").'.pdf', [
            'Content-Type' => 'application/pdf', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]);
    }
}
