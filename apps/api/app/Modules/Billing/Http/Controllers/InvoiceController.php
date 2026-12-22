<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Modules\Billing\Http\Requests\SaveInvoiceRequest;
use App\Modules\Billing\Services\Invoices;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

/** Invoices, credit notes and the VAT summary (Sprint 22C, ADR-0048). */
final readonly class InvoiceController
{
    public function __construct(private Invoices $invoices) {}

    /**
     * A company's invoices and credit notes: drafts first, then newest.
     *
     * @response array{data: array{invoices: list<array{id: string, kind: string, number: string|null, status: string, title: string|null, bill_to_name: string|null, client_id: string|null, issued_on: string, due_on: string|null, total_minor: int, credited_minor: int, overdue: bool}>, can_manage: bool}}
     */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'uuid'], 'kind' => ['nullable', 'in:invoice,credit_note'], 'status' => ['nullable', 'in:draft,issued'],
            'client_id' => ['nullable', 'uuid'], 'q' => ['nullable', 'string', 'max:100'],
        ]);
        $filter = [];
        foreach (['kind', 'status', 'client_id', 'q'] as $k) {
            $filter[$k] = isset($data[$k]) ? (string) $data[$k] : null;
        }

        return response()->json(['data' => $this->invoices->list((string) $data['company_id'], $filter)]);
    }

    /**
     * A blank draft invoice.
     *
     * @response 201 array{data: array<string, mixed>}
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], 'client_id' => ['nullable', 'uuid']]);

        return response()->json(['data' => $this->invoices->create((string) $data['company_id'], isset($data['client_id']) ? (string) $data['client_id'] : null)], 201);
    }

    /**
     * The invoice for an accepted quote, with the lines the client chose.
     *
     * @response 201 array{data: array<string, mixed>}
     */
    public function fromQuote(string $quote): JsonResponse
    {
        return response()->json(['data' => $this->invoices->fromQuote($quote)], 201);
    }

    /** @response array{data: array<string, mixed>} */
    public function show(string $invoice): JsonResponse
    {
        return response()->json(['data' => $this->invoices->show($invoice)]);
    }

    /**
     * Saves a draft's details and lines. The server works out VAT and totals.
     *
     * @response array{data: array<string, mixed>}
     */
    public function update(SaveInvoiceRequest $request, string $invoice): JsonResponse
    {
        return response()->json(['data' => $this->invoices->save($invoice, $request->payload())]);
    }

    /**
     * Issues a draft: gives it the company's next number and locks it.
     *
     * @response array{data: array<string, mixed>}
     */
    public function issue(string $invoice): JsonResponse
    {
        return response()->json(['data' => $this->invoices->issue($invoice)]);
    }

    /**
     * Starts a credit note for an issued invoice, filled with its lines.
     *
     * @response 201 array{data: array<string, mixed>}
     */
    public function credit(Request $request, string $invoice): JsonResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);

        return response()->json(['data' => $this->invoices->credit($invoice, isset($data['reason']) ? trim(strip_tags((string) $data['reason'])) ?: null : null)], 201);
    }

    /** Removes a draft. */
    public function destroy(string $invoice): Response
    {
        $this->invoices->delete($invoice);

        return response()->noContent();
    }

    /** The invoice or credit note as a PDF. */
    public function pdf(string $invoice): Response
    {
        [$name, $bytes] = $this->invoices->pdfFor($invoice);

        return response($bytes, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.addcslashes($name, '"\\').'"',
            'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    /**
     * Output VAT for a period (default: the last two full months), with every
     * document. `format=csv` downloads it.
     *
     * @response array{data: array{from: string, to: string, by_code: list<array{vat_code: string, net_minor: int, vat_minor: int}>, totals: array{net_minor: int, vat_minor: int, total_minor: int}, documents: list<array<string, mixed>>}}
     */
    public function vat(Request $request): JsonResponse|Response
    {
        $data = $request->validate([
            'company_id' => ['required', 'uuid'], 'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'format' => ['nullable', 'in:json,csv'],
        ]);
        $start = Carbon::now('Africa/Johannesburg')->startOfMonth()->subMonths(2);
        $from = (string) ($data['from'] ?? $start->toDateString());
        $to = (string) ($data['to'] ?? $start->copy()->addMonths(2)->subDay()->toDateString());
        $summary = $this->invoices->vatSummary((string) $data['company_id'], $from, $to);
        if (($data['format'] ?? 'json') !== 'csv') {
            return response()->json(['data' => $summary]);
        }
        $cell = static function (mixed $v): string {
            $s = (string) $v;
            if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true) && ! is_numeric($s)) {
                $s = "'".$s; // never a formula in a spreadsheet
            }

            return '"'.str_replace('"', '""', $s).'"';
        };
        $money = static fn (int $minor): string => number_format($minor / 100, 2, '.', '');
        $lines = [implode(',', array_map($cell, ['Date', 'Type', 'Number', 'Client', 'Client VAT number', 'Excl. VAT', 'VAT', 'Incl. VAT']))];
        foreach ($summary['documents'] as $d) {
            $lines[] = implode(',', array_map($cell, [$d['issued_on'], $d['kind'] === 'credit_note' ? 'Credit note' : 'Tax invoice', $d['number'], $d['client'], $d['client_vat_number'],
                $money((int) $d['net_minor']), $money((int) $d['vat_minor']), $money((int) $d['total_minor'])]));
        }
        $lines[] = implode(',', array_map($cell, ['', 'Total', '', '', '', $money($summary['totals']['net_minor']), $money($summary['totals']['vat_minor']), $money($summary['totals']['total_minor'])]));

        return response(implode("\r\n", $lines)."\r\n", 200, ['Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="vat-'.$from.'-to-'.$to.'.csv"', 'Cache-Control' => 'private, no-store']);
    }
}
