<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Http\Controllers;

use App\Modules\Purchasing\Http\Requests\MarkPaidRequest;
use App\Modules\Purchasing\Http\Requests\MarkReadyRequest;
use App\Modules\Purchasing\Http\Requests\OwedRequest;
use App\Modules\Purchasing\Http\Requests\ToPayRequest;
use App\Modules\Purchasing\Services\Payables;
use Illuminate\Http\JsonResponse;

/** What we owe suppliers and getting it paid (Sprint R3, ADR-0169). The hub never moves money. */
final readonly class PayablesController
{
    public function __construct(private Payables $payables) {}

    /**
     * What's to pay: confirmed supplier invoices not paid yet, with totals (overdue, due this week) and open bank batches.
     *
     * @response array{data: array<string, mixed>}
     */
    public function index(ToPayRequest $request): JsonResponse
    {
        $data = $request->validated();

        return response()->json(['data' => $this->payables->toPay(isset($data['company_id']) ? (string) $data['company_id'] : null, isset($data['show']) ? (string) $data['show'] : null)]);
    }

    /**
     * What we owe each supplier, by how late it is (not due yet, 1–30, 31–60, 61–90 and over 90 days late).
     *
     * @response array{data: array<string, mixed>}
     */
    public function suppliers(OwedRequest $request): JsonResponse
    {
        $data = $request->validated();

        return response()->json(['data' => $this->payables->owedBySupplier(isset($data['company_id']) ? (string) $data['company_id'] : null)]);
    }

    /**
     * Marks invoices ready to pay. Ones that reach the company's approval limit for supplier payments go for approval first.
     *
     * @response array{data: array{ready: int, waiting: int, skipped: list<array{id: string, why: string}>, words: string}}
     */
    public function ready(MarkReadyRequest $request): JsonResponse
    {
        /** @var list<string> $ids */
        $ids = array_values(array_map('strval', (array) $request->validated('invoice_ids')));

        return response()->json(['data' => $this->payables->markReady($ids)]);
    }

    /**
     * Marks one invoice paid, paid outside a bank batch: the day the bank paid it and its reference.
     *
     * @response array{data: array<string, mixed>}
     */
    public function paid(MarkPaidRequest $request, string $invoice): JsonResponse
    {
        $data = $request->validated();

        return response()->json(['data' => $this->payables->payByHand($invoice, (string) $data['paid_on'], isset($data['reference']) ? (string) $data['reference'] : null)]);
    }

    /**
     * Takes back a payment marked by mistake (or one the bank returned); the invoice is ready to pay again.
     *
     * @response array{data: array<string, mixed>}
     */
    public function undo(string $invoice): JsonResponse
    {
        return response()->json(['data' => $this->payables->undo($invoice)]);
    }
}
