<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Modules\Billing\Http\Requests\RepeatInvoiceRequest;
use App\Modules\Billing\Services\RecurringInvoices;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Repeating invoices: set up from an invoice, change, pause, resume and stop (Batch C, ADR-0171). */
final readonly class RecurringInvoiceController
{
    public function __construct(private RecurringInvoices $repeats) {}

    /**
     * A company's repeating invoices: running first, with the next date and what was made lately.
     *
     * @response array{data: array{repeats: list<array{id: string, bill_to_name: string|null, title: string|null, total_minor: int, frequency: string, day_of_month: int|null, starts_on: string, ends_on: string|null, max_count: int|null, mode: string, send_email: bool, email_to: string|null, status: string, next_on: string|null, made_count: int, problem: string|null, recent: list<array{period_on: string, invoice_id: string|null, number: string|null, outcome: string, note: string|null}>, lock_version: int}>, can_manage: bool}}
     */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid']]);

        return response()->json(['data' => $this->repeats->list((string) $data['company_id'])]);
    }

    /**
     * "Repeat this invoice": copies its client, lines and terms and makes a new one on each date.
     *
     * @response 201 array{data: array<string, mixed>}
     */
    public function store(RepeatInvoiceRequest $request, string $invoice): JsonResponse
    {
        return response()->json(['data' => $this->repeats->create($invoice, $request->payload())], 201);
    }

    /** @response array{data: array<string, mixed>} */
    public function show(string $repeat): JsonResponse
    {
        return response()->json(['data' => $this->repeats->show($repeat)]);
    }

    /**
     * Changes how often, the dates, or whether each invoice is finished or kept as a draft.
     *
     * @response array{data: array<string, mixed>}
     */
    public function update(RepeatInvoiceRequest $request, string $repeat): JsonResponse
    {
        return response()->json(['data' => $this->repeats->update($repeat, $request->payload())]);
    }

    /** @response array{data: array<string, mixed>} */
    public function pause(string $repeat): JsonResponse
    {
        return response()->json(['data' => $this->repeats->pause($repeat)]);
    }

    /**
     * Carries on from the next date from today (dates missed while paused are skipped).
     *
     * @response array{data: array<string, mixed>}
     */
    public function resume(string $repeat): JsonResponse
    {
        return response()->json(['data' => $this->repeats->resume($repeat)]);
    }

    /**
     * Stops for good; invoices already made stay.
     *
     * @response array{data: array<string, mixed>}
     */
    public function stop(string $repeat): JsonResponse
    {
        return response()->json(['data' => $this->repeats->stop($repeat)]);
    }
}
