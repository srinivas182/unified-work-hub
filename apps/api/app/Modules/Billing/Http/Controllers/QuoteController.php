<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Modules\Billing\Http\Requests\SaveQuoteRequest;
use App\Modules\Billing\Services\LineWriter;
use App\Modules\Billing\Services\Quotes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Quotes (Sprint 22A, ADR-0046). */
final readonly class QuoteController
{
    public function __construct(private Quotes $quotes, private LineWriter $writer) {}

    /**
     * A company's quotes, newest change first.
     *
     * @response array{data: array{quotes: list<array{id: string, number: string, status: string, title: string|null, client_id: string|null, client_name: string|null, bill_to_name: string|null, total_minor: int, currency: string, issued_on: string, valid_until: string|null, updated_at: string|null}>, can_manage: bool}}
     */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'uuid'],
            'status' => ['nullable', 'in:draft'],
            'client_id' => ['nullable', 'uuid'],
            'deal_id' => ['nullable', 'uuid'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $filter = [];
        foreach (['status', 'client_id', 'deal_id', 'q'] as $key) {
            $filter[$key] = isset($data[$key]) ? (string) $data[$key] : null;
        }

        return response()->json(['data' => $this->quotes->list((string) $data['company_id'], $filter)]);
    }

    /**
     * Starts a draft quote, from a deal or a client when given.
     *
     * @response 201 array{data: array<string, mixed>}
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'uuid'],
            'client_id' => ['nullable', 'uuid'],
            'deal_id' => ['nullable', 'uuid'],
            'title' => ['nullable', 'string', 'max:160'],
        ]);
        $quote = $this->quotes->create(
            (string) $data['company_id'],
            isset($data['client_id']) ? (string) $data['client_id'] : null,
            isset($data['deal_id']) ? (string) $data['deal_id'] : null,
            isset($data['title']) ? trim(strip_tags((string) $data['title'])) : null,
        );

        return response()->json(['data' => $quote], 201);
    }

    /**
     * A quote with its lines, totals and the company's details.
     *
     * @response array{data: array<string, mixed>}
     */
    public function show(string $quote): JsonResponse
    {
        return response()->json(['data' => $this->quotes->show($quote)]);
    }

    /**
     * Saves a draft: details and, when given, all its lines. The server works
     * out VAT and the totals. Send `lock_version` to avoid overwriting
     * someone else's changes (409 if it has changed).
     *
     * @response array{data: array<string, mixed>}
     */
    public function update(SaveQuoteRequest $request, string $quote): JsonResponse
    {
        return response()->json(['data' => $this->quotes->save($quote, $request->payload())]);
    }

    /**
     * A new draft copied from this quote, with a new number and today's date.
     *
     * @response 201 array{data: array<string, mixed>}
     */
    public function duplicate(string $quote): JsonResponse
    {
        return response()->json(['data' => $this->quotes->duplicate($quote)], 201);
    }

    /** Removes a draft quote. */
    public function destroy(string $quote): Response
    {
        $this->quotes->delete($quote);

        return response()->noContent();
    }

    /**
     * Suggested lines from a description of the work, priced from saved
     * items. A suggestion only; nothing is saved.
     *
     * @response array{data: array{lines: list<array{description: string, quantity_milli: int, unit: string|null, unit_price_minor: int, vat_code: string, item_id: string|null, needs_price: bool}>, from_ai: bool}}
     */
    public function writeLines(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], 'text' => ['required', 'string', 'min:3', 'max:3000']]);

        return response()->json(['data' => $this->writer->suggest((string) $data['company_id'], strip_tags((string) $data['text']))]);
    }

    /**
     * What this company last put in "Bill to" for a client.
     *
     * @response array{data: array{name?: string, email?: string, phone?: string, address?: string, vat_number?: string}}
     */
    public function billTo(Request $request, string $client): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid']]);

        return response()->json(['data' => (object) $this->quotes->billToFor((string) $data['company_id'], $client)]);
    }
}
