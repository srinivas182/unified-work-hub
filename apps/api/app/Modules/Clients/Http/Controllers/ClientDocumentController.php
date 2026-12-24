<?php

declare(strict_types=1);

namespace App\Modules\Clients\Http\Controllers;

use App\Modules\Clients\Services\ClientDocuments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Documents asked of a client (FICA), for staff and on the client's own page (Sprint 27A). */
final readonly class ClientDocumentController
{
    public function __construct(private ClientDocuments $documents) {}

    public function index(string $client): JsonResponse
    {
        return response()->json(['data' => $this->documents->list($client)]);
    }

    /** Ask the client for documents; returns their private link (and emails it if asked). */
    public function request(Request $request, string $client): JsonResponse
    {
        $d = $request->validate(['company_id' => ['required', 'uuid'], 'kinds' => ['required', 'array', 'min:1', 'max:10'], 'kinds.*' => ['string', 'max:24'],
            'note' => ['nullable', 'string', 'max:500'], 'email' => ['nullable', 'boolean']]);

        return response()->json(['data' => $this->documents->request($client, (string) $d['company_id'], array_values(array_map('strval', (array) $d['kinds'])),
            isset($d['note']) ? (string) $d['note'] : null, (bool) ($d['email'] ?? true))], 201);
    }

    public function accept(string $document): JsonResponse
    {
        return response()->json(['data' => $this->documents->accept($document)]);
    }

    public function reject(Request $request, string $document): JsonResponse
    {
        $d = $request->validate(['reason' => ['required', 'string', 'max:300']]);

        return response()->json(['data' => $this->documents->reject($document, (string) $d['reason'])]);
    }

    public function fileLink(string $document): JsonResponse
    {
        return response()->json(['data' => ['url' => $this->documents->fileLink($document)]]);
    }

    /** The signed download (the signature is the permission). */
    public function file(Request $request, string $document): StreamedResponse
    {
        $file = $this->documents->file((string) $request->attributes->get('uwh.group_id'), $document);
        abort_if($file === null, 404);

        return $this->documents->disk()->download($file['path'], $file['name'], [
            'Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]);
    }

    /** The client's own page: what's needed and their open work. */
    public function page(string $token): JsonResponse
    {
        return response()->json(['data' => $this->documents->page($token)]);
    }

    public function upload(Request $request, string $token, string $document): JsonResponse
    {
        $request->validate(['file' => ['required', 'file', 'mimes:jpg,jpeg,png,heic,webp,pdf', 'max:10240']]);
        $file = $request->file('file');
        abort_unless($file instanceof UploadedFile, 422);

        return response()->json(['data' => $this->documents->upload($token, $document, $file)]);
    }
}
