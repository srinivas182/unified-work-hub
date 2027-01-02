<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Modules\Billing\Http\Requests\AskDepositRequest;
use App\Modules\Billing\Http\Requests\SaveInvoiceRequest;
use App\Modules\Billing\Services\EInvoices;
use App\Modules\Billing\Services\EInvoicing;
use App\Modules\Billing\Services\Invoices;
use App\Modules\Billing\Services\InvoiceSending;
use App\Modules\Billing\Services\PaymentReminders;
use App\Modules\Billing\Services\Payments;
use App\Modules\Billing\Services\Receivables;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Invoices, credit notes and the VAT summary (Sprint 22C, ADR-0048). */
final readonly class InvoiceController
{
    public function __construct(
        private Invoices $invoices,
        private InvoiceSending $sending,
        private Payments $payments,
        private PaymentReminders $reminders,
        private Receivables $receivables,
    ) {}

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

    /**
     * "Ask for a deposit" on an accepted quote: a draft deposit invoice for a percentage of the quote or an amount (VAT included).
     * The final invoice takes issued deposits off.
     *
     * @response 201 array{data: array<string, mixed>}
     */
    public function deposit(AskDepositRequest $request, string $quote): JsonResponse
    {
        return response()->json(['data' => $this->invoices->deposit($quote, $request->percentBp(), $request->amountMinor())], 201);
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
     * Whether the invoice is ready as a structured e-invoice (EN 16931 / Peppol BIS Billing 3.0), and what's missing (Sprint 32D).
     *
     * @response array{data: array{ready: bool, standard: string, missing: list<array{field: string, fix: string}>}}
     */
    public function eInvoice(string $invoice, EInvoices $einvoices): JsonResponse
    {
        $model = $einvoices->find($invoice);
        $missing = $einvoices->missing($model);

        return response()->json(['data' => ['ready' => $missing === [], 'standard' => 'EN 16931 · Peppol BIS Billing 3.0 (UBL 2.1)', 'missing' => $missing]]);
    }

    /** Download the invoice as a UBL e-invoice (Sprint 32D). */
    public function eInvoiceXml(string $invoice, EInvoices $einvoices): Response
    {
        $model = $einvoices->find($invoice);
        $xml = $einvoices->xml($model);
        $name = ($model->kind === 'credit_note' ? 'Credit note ' : 'Invoice ').$model->number.'.xml';

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="'.addcslashes($name, '"\\').'"',
            'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    /** How ready recent invoices are for e-invoicing, what to fix, and where SARS stands (Sprint 45D). */
    public function eInvoicing(Request $request, EInvoicing $einvoicing): JsonResponse
    {
        $d = $request->validate(['company_id' => ['required', 'uuid'], 'days' => ['nullable', 'integer', 'in:30,90,365']]);

        return response()->json(['data' => $einvoicing->readiness((string) $d['company_id'], (int) ($d['days'] ?? 90))]);
    }

    /** The ready invoices of a period as UBL XML in a zip (Sprint 45D). */
    public function eInvoicingExport(Request $request, EInvoicing $einvoicing): BinaryFileResponse
    {
        $d = $request->validate(['company_id' => ['required', 'uuid'], 'from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from']]);
        $zip = $einvoicing->export((string) $d['company_id'], (string) $d['from'], (string) $d['to']);

        return response()->download($zip['path'], $zip['name'], ['Content-Type' => 'application/zip', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
            'X-Uwh-Exported' => (string) $zip['count'], 'X-Uwh-Skipped' => (string) $zip['skipped']])->deleteFileAfterSend();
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

    /**
     * Sends an issued invoice by email (with the PDF) or WhatsApp, or makes a
     * link. The client's page lets them pay online or by EFT.
     *
     * @response array{data: array{url: string, invoice: array<string, mixed>}}
     */
    public function send(Request $request, string $invoice): JsonResponse
    {
        $data = $request->validate([
            'channel' => ['required', Rule::in(['email', 'whatsapp', 'link'])],
            'to' => [Rule::requiredIf(fn (): bool => in_array($request->input('channel'), ['email', 'whatsapp'], true)), 'nullable', 'string', 'max:160',
                $request->input('channel') === 'email' ? 'email:rfc' : 'regex:/^\+?[0-9 ]{9,16}$/'],
            'message' => ['nullable', 'string', 'max:2000'],
        ], ['to.regex' => 'Enter a cell number, for example +27 82 555 0142.']);
        $to = isset($data['to']) ? trim((string) $data['to']) : null;
        if ($data['channel'] === 'whatsapp' && $to !== null) {
            $digits = (string) preg_replace('/\D/', '', $to);
            $to = '+'.(str_starts_with($digits, '0') ? '27'.substr($digits, 1) : $digits);
        }
        $sent = $this->sending->send($this->invoices->find($invoice), (string) $data['channel'], $to, isset($data['message']) ? strip_tags((string) $data['message']) : null);

        return response()->json(['data' => ['url' => $sent['url'], 'invoice' => $this->invoices->show($invoice)]]);
    }

    /**
     * Records money received by hand (EFT, cash, card), never more than is owed.
     *
     * @response 201 array{data: array<string, mixed>}
     */
    public function recordPayment(Request $request, string $invoice): JsonResponse
    {
        $data = $request->validate([
            'amount_minor' => ['required', 'integer', 'min:1', 'max:100000000000'],
            'method' => ['required', Rule::in(Payments::METHODS)],
            'received_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now('Africa/Johannesburg')->addDay()->toDateString()],
            'reference' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:300'],
        ], ['received_on.before_or_equal' => 'The date can’t be in the future.']);
        $this->payments->record($this->invoices->find($invoice), (int) $data['amount_minor'], (string) $data['method'], (string) $data['received_on'],
            isset($data['reference']) ? strip_tags((string) $data['reference']) : null, isset($data['note']) ? strip_tags((string) $data['note']) : null);

        return response()->json(['data' => $this->invoices->show($invoice)], 201);
    }

    /** Removes a payment recorded by mistake (not online payments). */
    public function removePayment(string $payment): Response
    {
        $this->payments->remove($payment);

        return response()->noContent();
    }

    /**
     * Sends a polite payment reminder now: WhatsApp first, otherwise email.
     *
     * @response array{data: array{channel: string}}
     */
    public function remind(string $invoice): JsonResponse
    {
        return response()->json(['data' => $this->reminders->now($this->invoices->find($invoice))]);
    }

    /**
     * Who owes us: unpaid issued invoices by how late they are, and totals per client.
     *
     * @response array{data: array{buckets: array<string, int>, total_minor: int, clients: list<array<string, mixed>>, invoices: list<array<string, mixed>>, can_manage: bool}}
     */
    public function receivables(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid']]);

        return response()->json(['data' => $this->receivables->board((string) $data['company_id'])]);
    }
}
