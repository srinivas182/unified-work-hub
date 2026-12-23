<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Modules\Billing\Services\PublicQuotes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The client's quote page (Sprint 22B). The personal link's token is the only
 * key; it opens one quote and nothing else.
 *
 * @unauthenticated
 */
final readonly class PublicQuoteController
{
    public function __construct(private PublicQuotes $quotes) {}

    /** @response array{data: array<string, mixed>} */
    public function show(string $token): JsonResponse
    {
        return response()->json(['data' => $this->quotes->show($token)]);
    }

    public function pdf(string $token): Response
    {
        return response($this->quotes->pdf($token), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="quote.pdf"',
            'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    /**
     * Accept: your full name as your signature, your agreement, and the
     * optional lines you want. A drawing is optional.
     *
     * @response array{data: array<string, mixed>}
     */
    public function accept(Request $request, string $token): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'agree' => ['accepted'],
            'drawing' => ['nullable', 'string', 'max:300000', 'regex:/^data:image\/png;base64,[A-Za-z0-9+\/=]+$/'],
            'chosen' => ['sometimes', 'array', 'max:200'],
            'chosen.*' => ['uuid'],
        ], ['agree.accepted' => 'Tick the box to agree to the quote and its terms.']);

        return response()->json(['data' => $this->quotes->accept($token, trim(strip_tags((string) $data['name'])), $data['drawing'] ?? null,
            array_values(array_map('strval', (array) ($data['chosen'] ?? []))), $request->ip())]);
    }

    /** @response array{data: array<string, mixed>} */
    public function decline(Request $request, string $token): JsonResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);

        return response()->json(['data' => $this->quotes->decline($token, isset($data['reason']) ? strip_tags((string) $data['reason']) : null)]);
    }

    /**
     * The client asks a question about the quote.
     *
     * @response 201 array{data: array<string, mixed>}
     */
    public function ask(Request $request, string $token): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'body' => ['required', 'string', 'max:4000']]);

        return response()->json(['data' => $this->quotes->ask($token, (string) $data['name'], (string) $data['body'])], 201);
    }
}
