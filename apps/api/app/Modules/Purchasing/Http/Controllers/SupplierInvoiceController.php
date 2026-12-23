<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Http\Controllers;

use App\Modules\Purchasing\Services\SupplierInvoices;
use App\Support\Http\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;

/** The supplier invoice inbox (Sprint 23C, ADR-0052). */
final readonly class SupplierInvoiceController
{
    public function __construct(private SupplierInvoices $invoices) {}

    /**
     * Supplier invoices to check (and done ones), with the addresses suppliers send them to.
     *
     * @response array{data: array{invoices: list<array<string, mixed>>, counts: array<string, int>, addresses: list<array{company_id: string|null, company: string, address: string}>}}
     */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['status' => ['nullable', 'in:reading,to_check,confirmed,rejected'], 'company_id' => ['nullable', 'uuid']]);

        return response()->json(['data' => $this->invoices->list(isset($data['status']) ? (string) $data['status'] : null, isset($data['company_id']) ? (string) $data['company_id'] : null)]);
    }

    /** @response array{data: array<string, mixed>} */
    public function show(string $invoice): JsonResponse
    {
        return response()->json(['data' => $this->invoices->show($invoice)]);
    }

    /**
     * Adds an invoice received another way (PDF or photo); the AI reads it.
     *
     * @response 201 array{data: array<string, mixed>}
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], 'file' => ['required', 'file', 'max:10240']]);
        $file = $request->file('file');
        if (! $file instanceof UploadedFile) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Add the invoice.', ['errors' => ['file' => ['Add the invoice.']]]);
        }

        return response()->json(['data' => $this->invoices->upload((string) $data['company_id'], $file)], 201);
    }

    /**
     * Corrects what the AI read, or picks the company, supplier or order.
     *
     * @response array{data: array<string, mixed>}
     */
    public function update(Request $request, string $invoice): JsonResponse
    {
        $data = $request->validate([
            'lock_version' => ['sometimes', 'integer', 'min:1'], 'company_id' => ['sometimes', 'nullable', 'uuid'], 'order_id' => ['sometimes', 'nullable', 'uuid'],
            'supplier_id' => ['sometimes', 'nullable', 'uuid'], 'supplier_name' => ['sometimes', 'nullable', 'string', 'max:160'],
            'supplier_vat_number' => ['sometimes', 'nullable', 'regex:/^4\d{9}$/'], 'invoice_number' => ['sometimes', 'nullable', 'string', 'max:60'],
            'invoice_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'], 'due_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'vat_charged' => ['sometimes', 'boolean'], 'subtotal_minor' => ['sometimes', 'integer', 'min:0', 'max:10000000000'],
            'vat_minor' => ['sometimes', 'integer', 'min:0', 'max:10000000000'], 'total_minor' => ['sometimes', 'integer', 'min:0', 'max:10000000000'],
        ]);

        return response()->json(['data' => $this->invoices->update($invoice, $data)]);
    }

    /**
     * Confirms the invoice. Warnings (no order, more than ordered or arrived, a look-alike, an unchecked bank change) each need a reason; duplicates can't be confirmed.
     *
     * @response array{data: array<string, mixed>}
     */
    public function confirm(Request $request, string $invoice): JsonResponse
    {
        $data = $request->validate(['reasons' => ['sometimes', 'array'], 'reasons.*' => ['nullable', 'string', 'max:300']]);
        /** @var array<string, string> $reasons */
        $reasons = array_filter(array_map(fn ($r) => is_string($r) ? $r : '', (array) ($data['reasons'] ?? [])));

        return response()->json(['data' => $this->invoices->confirm($invoice, $reasons)]);
    }

    /**
     * Rejects the invoice; the supplier gets the reason by email.
     *
     * @response array{data: array<string, mixed>}
     */
    public function reject(Request $request, string $invoice): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        return response()->json(['data' => $this->invoices->reject($invoice, (string) $data['reason'])]);
    }

    /**
     * Asks the supplier something about the invoice; their email reply lands here.
     *
     * @response 201 array{data: array<string, mixed>}
     */
    public function message(Request $request, string $invoice): JsonResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:4000']]);

        return response()->json(['data' => $this->invoices->message($invoice, (string) $data['body'])], 201);
    }

    /** Opens the invoice file through its signed link. */
    public function file(Request $request, string $invoice): Response
    {
        $i = $this->invoices->forDownload((string) $request->attributes->get('uwh.group_id'), $invoice)
            ?? throw new ProblemException(404, 'not-found', 'Not found', 'This invoice is no longer available.');
        $inline = in_array($i->file_mime, ['image/jpeg', 'image/png', 'image/webp'], true);

        return response($this->invoices->bytes($i), 200, [
            'Content-Type' => $inline ? $i->file_mime : 'application/octet-stream',
            'Content-Disposition' => ($inline ? 'inline' : 'attachment').'; filename="'.addcslashes($i->file_name, '"\\').'"',
            'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; sandbox", 'Cache-Control' => 'private, no-store',
        ]);
    }
}
