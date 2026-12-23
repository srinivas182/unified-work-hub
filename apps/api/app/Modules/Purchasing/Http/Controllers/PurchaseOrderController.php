<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Http\Controllers;

use App\Modules\Purchasing\Http\Requests\SaveOrderRequest;
use App\Modules\Purchasing\Services\PurchaseOrders;
use App\Modules\Purchasing\Services\PurchasingSettings;
use App\Modules\Purchasing\Services\Receiving;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Purchase orders, deliveries and purchasing settings (Sprint 23A, ADR-0050). */
final readonly class PurchaseOrderController
{
    public function __construct(private PurchaseOrders $orders, private Receiving $receiving, private PurchasingSettings $settings) {}

    /**
     * A company's purchase orders. People who only receive goods see open ones.
     *
     * @response array{data: array{orders: list<array{id: string, number: string, status: string, title: string|null, supplier_name: string|null, total_minor: int, received_minor: int, expected_on: string|null, late: bool, sent_at: string|null, job_id: string|null}>, can_order: bool}}
     */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], 'status' => ['nullable', 'in:open,draft,sent,part_received,received,closed,cancelled']]);

        return response()->json(['data' => $this->orders->list((string) $data['company_id'], isset($data['status']) ? (string) $data['status'] : null)]);
    }

    /** @response 201 array{data: array<string, mixed>} */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid']]);

        return response()->json(['data' => $this->orders->create((string) $data['company_id'])], 201);
    }

    /**
     * Makes the order for an approved request.
     *
     * @response 201 array{data: array<string, mixed>}
     */
    public function fromRequest(string $purchaseRequest): JsonResponse
    {
        return response()->json(['data' => $this->orders->fromRequest($purchaseRequest)], 201);
    }

    /** @response array{data: array<string, mixed>} */
    public function show(string $order): JsonResponse
    {
        return response()->json(['data' => $this->orders->show($order)]);
    }

    /** @response array{data: array<string, mixed>} */
    public function update(SaveOrderRequest $request, string $order): JsonResponse
    {
        return response()->json(['data' => $this->orders->save($order, $request->validated())]);
    }

    /**
     * Sends the order by email with the PDF, or marks it sent (`shared`) after sharing the PDF yourself.
     *
     * @response array{data: array<string, mixed>}
     */
    public function send(Request $request, string $order): JsonResponse
    {
        $data = $request->validate(['channel' => ['required', 'in:email,shared'], 'to' => ['required_if:channel,email', 'nullable', 'email:rfc', 'max:254'],
            'message' => ['nullable', 'string', 'max:2000']]);

        return response()->json(['data' => $this->orders->send($order, (string) $data['channel'], isset($data['to']) ? (string) $data['to'] : null,
            isset($data['message']) ? (string) $data['message'] : null)]);
    }

    public function pdf(string $order): Response
    {
        [$name, $bytes] = $this->orders->pdfFor($order);

        return response($bytes, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.addcslashes($name, '"\\').'"',
            'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    /** @response array{data: array<string, mixed>} */
    public function cancel(Request $request, string $order): JsonResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:300']]);

        return response()->json(['data' => $this->orders->cancel($order, isset($data['reason']) ? (string) $data['reason'] : null)]);
    }

    /**
     * Closes an order that arrived in part: the rest isn't coming.
     *
     * @response array{data: array<string, mixed>}
     */
    public function close(Request $request, string $order): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:300']]);

        return response()->json(['data' => $this->orders->close($order, (string) $data['reason'])]);
    }

    /**
     * Records what arrived, line by line, with anything wrong and photos of the delivery note.
     *
     * @response 201 array{data: array<string, mixed>}
     */
    public function receive(Request $request, string $order): JsonResponse
    {
        $data = $request->validate([
            'lines' => ['required', 'array', 'min:1', 'max:200'], 'lines.*.line_id' => ['required', 'uuid'],
            'lines.*.quantity_milli' => ['required', 'integer', 'min:0', 'max:100000000'], 'lines.*.problem' => ['nullable', 'string', 'max:300'],
            'note' => ['nullable', 'string', 'max:2000'], 'received_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:tomorrow'],
            'photo_ids' => ['sometimes', 'array', 'max:8'], 'photo_ids.*' => ['uuid'],
        ]);
        /** @var list<array{line_id: string, quantity_milli: int, problem?: string|null}> $lines */
        $lines = array_values($data['lines']);

        return response()->json(['data' => $this->receiving->receive($order, $lines, isset($data['note']) ? (string) $data['note'] : null,
            array_values(array_map('strval', (array) ($data['photo_ids'] ?? []))), isset($data['received_on']) ? (string) $data['received_on'] : null)], 201);
    }

    /** @response array{data: array{request_prefix: string, order_prefix: string, receipt_prefix: string, deliver_to: string|null, order_terms: string|null, approve_below_minor: int|null, match_tolerance_minor: int, can_manage: bool}} */
    public function settings(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid']]);

        return response()->json(['data' => $this->settings->show((string) $data['company_id'])]);
    }

    /** @response array{data: array<string, mixed>} */
    public function saveSettings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'uuid'],
            'request_prefix' => ['sometimes', 'string', 'max:10', 'regex:/^[A-Za-z0-9-]{1,10}$/'],
            'order_prefix' => ['sometimes', 'string', 'max:10', 'regex:/^[A-Za-z0-9-]{1,10}$/'],
            'receipt_prefix' => ['sometimes', 'string', 'max:10', 'regex:/^[A-Za-z0-9-]{1,10}$/'],
            'deliver_to' => ['sometimes', 'nullable', 'string', 'max:500'],
            'order_terms' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'approve_below_minor' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000000000'],
            'match_tolerance_minor' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
        ]);
        $company = (string) $data['company_id'];
        unset($data['company_id']);

        /** @var array{request_prefix?: string, order_prefix?: string, receipt_prefix?: string, deliver_to?: string|null, order_terms?: string|null, approve_below_minor?: int|null, match_tolerance_minor?: int} $data */
        return response()->json(['data' => $this->settings->update($company, $data)]);
    }
}
