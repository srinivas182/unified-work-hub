<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Contracts\SalesDocuments;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\InvoiceLine;
use App\Modules\Billing\Models\Item;
use App\Modules\Billing\Models\Payment;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Http\ProblemException;

/** Issued documents and payments as the books need them (Sprint 32C). Row-level security keeps it to the workspace. */
final class SalesDocumentsService implements SalesDocuments
{
    public function __construct(
        private readonly Payments $payments,
        private readonly ImportedInvoices $imported,
        private readonly DocumentPdf $pdf,
        private readonly BillingSettings $settings,
        private readonly Organisations $organisations,
    ) {}

    public function issuedPdf(string $invoiceId): ?array
    {
        $invoice = Invoice::query()->find($invoiceId);
        if (! $invoice instanceof Invoice || $invoice->status !== 'issued' || $invoice->number === null) {
            return null;
        }
        $brand = $this->organisations->mailBrand($invoice->company_id);
        $credited = $invoice->credited_invoice_id !== null ? Invoice::query()->whereKey($invoice->credited_invoice_id)->value('number') : null;
        $label = $invoice->kind === Invoice::CREDIT_NOTE ? 'Credit note' : 'Invoice';
        $client = isset($invoice->bill_to['name']) && is_string($invoice->bill_to['name']) ? ' '.$invoice->bill_to['name'] : '';
        $name = trim(preg_replace('/[^\pL\pN .\-]+/u', '', "{$label} {$invoice->number}{$client}") ?? $invoice->number).'.pdf';

        return ['name' => $name, 'bytes' => $this->pdf->invoice($invoice, $this->settings->for($invoice->company_id),
            ['name' => $brand->name, 'color' => $brand->toView()['color']], is_string($credited) ? $credited : null)];
    }

    public function document(string $invoiceId): ?array
    {
        $invoice = Invoice::query()->find($invoiceId);
        if (! $invoice instanceof Invoice || $invoice->status !== 'issued' || $invoice->number === null) {
            return null;
        }
        $sign = $invoice->kind === 'credit_note' ? -1 : 1;
        $lines = InvoiceLine::query()->where('invoice_id', $invoice->id)->where('kind', 'item')->orderBy('position')->get();

        return [
            'id' => $invoice->id, 'company_id' => $invoice->company_id, 'kind' => $invoice->kind, 'number' => $invoice->number,
            'issued_on' => $invoice->issued_on->toDateString(), 'due_on' => $invoice->due_on?->toDateString(), 'client_id' => $invoice->client_id,
            'client' => isset($invoice->bill_to['name']) && is_string($invoice->bill_to['name']) ? $invoice->bill_to['name'] : null,
            'net_minor' => $sign * $invoice->subtotal_minor, 'vat_minor' => $sign * $invoice->vat_minor, 'total_minor' => $sign * $invoice->total_minor,
            'lines' => array_values($lines->map(static fn (InvoiceLine $l): array => [
                'item_id' => $l->item_id, 'description' => $l->description, 'net_minor' => $sign * $l->net_minor, 'vat_minor' => $sign * $l->vat_minor,
            ])->all()),
        ];
    }

    public function issuedSince(string $companyId, string $from): array
    {
        return array_values(Invoice::query()->where('company_id', $companyId)->where('status', 'issued')->whereNotNull('number')
            ->where('issued_on', '>=', $from)->orderBy('issued_on')->orderBy('issued_at')->pluck('id')->map(strval(...))->all());
    }

    public function paymentsSince(string $companyId, string $from): array
    {
        $payments = Payment::query()->where('company_id', $companyId)->where('received_on', '>=', $from)->orderBy('received_on')->get();
        $invoices = Invoice::query()->whereIn('id', $payments->pluck('invoice_id')->unique()->values())->get(['id', 'number', 'client_id'])->keyBy('id');

        return array_values($payments->map(static fn (Payment $p): array => [
            'id' => $p->id, 'invoice_id' => $p->invoice_id, 'invoice_number' => $invoices[$p->invoice_id]->number ?? null,
            'client_id' => $invoices[$p->invoice_id]->client_id ?? null, 'amount_minor' => $p->amount_minor, 'method' => $p->method,
            'received_on' => $p->received_on->toDateString(),
        ])->all());
    }

    public function items(string $companyId): array
    {
        return array_values(Item::query()->where('company_id', $companyId)->where('archived', false)->orderBy('name')->get(['id', 'name'])
            ->map(static fn (Item $i): array => ['id' => $i->id, 'name' => $i->name])->all());
    }

    public function openInvoices(string $companyId): array
    {
        $invoices = Invoice::query()->where('company_id', $companyId)->where('kind', Invoice::INVOICE)->where('status', Invoice::ISSUED)->whereNotNull('number')
            ->orderBy('issued_on')->get(['id', 'number', 'bill_to', 'issued_on', 'total_minor']);
        if ($invoices->isEmpty()) {
            return [];
        }
        $ids = $invoices->pluck('id')->all();
        /** @var array<string, int> $paid */
        $paid = Payment::query()->whereIn('invoice_id', $ids)->selectRaw('invoice_id, sum(amount_minor) as s')->groupBy('invoice_id')->pluck('s', 'invoice_id')->map(fn ($v): int => (int) $v)->all();
        /** @var array<string, int> $credited */
        $credited = Invoice::query()->whereIn('credited_invoice_id', $ids)->where('status', Invoice::ISSUED)->selectRaw('credited_invoice_id, sum(total_minor) as s')
            ->groupBy('credited_invoice_id')->pluck('s', 'credited_invoice_id')->map(fn ($v): int => (int) $v)->all();
        $out = [];
        foreach ($invoices as $invoice) {
            $owed = $invoice->total_minor - ($paid[$invoice->id] ?? 0) - ($credited[$invoice->id] ?? 0);
            if ($owed > 0) {
                $out[] = ['id' => $invoice->id, 'number' => (string) $invoice->number,
                    'client' => isset($invoice->bill_to['name']) && is_string($invoice->bill_to['name']) ? $invoice->bill_to['name'] : null,
                    'issued_on' => $invoice->issued_on->toDateString(), 'owed_minor' => $owed];
            }
        }

        return $out;
    }

    public function recordPayment(string $invoiceId, int $amountMinor, string $receivedOn, ?string $reference): string
    {
        $invoice = Invoice::query()->find($invoiceId) ?? throw new ProblemException(404, 'not-found', 'Not found', 'That invoice doesn’t exist.');

        return (string) $this->payments->record($invoice, $amountMinor, 'eft', $receivedOn, $reference, 'Matched from the bank statement')['id'];
    }

    public function removePayment(string $paymentId): void
    {
        $this->payments->remove($paymentId);
    }

    public function receivablesAsAt(string $companyId, string $asAt): array
    {
        $docs = Invoice::query()->where('company_id', $companyId)->where('status', Invoice::ISSUED)->whereNotNull('number')->where('issued_on', '<=', $asAt)
            ->orderBy('issued_on')->get(['id', 'number', 'kind', 'client_id', 'bill_to', 'issued_on', 'due_on', 'total_minor', 'credited_invoice_id']);
        $ids = $docs->where('kind', Invoice::INVOICE)->pluck('id')->all();
        /** @var array<string, int> $paid */
        $paid = $ids === [] ? [] : Payment::query()->whereIn('invoice_id', $ids)->where('received_on', '<=', $asAt)->selectRaw('invoice_id, sum(amount_minor) as s')
            ->groupBy('invoice_id')->pluck('s', 'invoice_id')->map(fn ($v): int => (int) $v)->all();
        $credited = [];
        foreach ($docs as $d) {
            if ($d->kind === Invoice::CREDIT_NOTE && $d->credited_invoice_id !== null) {
                $credited[$d->credited_invoice_id] = ($credited[$d->credited_invoice_id] ?? 0) + $d->total_minor;
            }
        }
        $out = [];
        foreach ($docs as $d) {
            $name = isset($d->bill_to['name']) && is_string($d->bill_to['name']) ? $d->bill_to['name'] : null;
            if ($d->kind === Invoice::CREDIT_NOTE) {
                if ($d->credited_invoice_id === null) {
                    $out[] = ['id' => $d->id, 'number' => (string) $d->number, 'kind' => 'credit_note', 'client_id' => $d->client_id, 'client' => $name,
                        'issued_on' => $d->issued_on->toDateString(), 'due_on' => $d->issued_on->toDateString(), 'total_minor' => -$d->total_minor, 'owed_minor' => -$d->total_minor];
                }

                continue;
            }
            $owed = $d->total_minor - ($credited[$d->id] ?? 0) - ($paid[$d->id] ?? 0);
            if ($owed !== 0) {
                $out[] = ['id' => $d->id, 'number' => (string) $d->number, 'kind' => 'invoice', 'client_id' => $d->client_id, 'client' => $name,
                    'issued_on' => $d->issued_on->toDateString(), 'due_on' => ($d->due_on ?? $d->issued_on)->toDateString(), 'total_minor' => $d->total_minor, 'owed_minor' => $owed];
            }
        }

        return $out;
    }

    public function vatSupplies(string $companyId, string $from, string $to): array
    {
        $docs = Invoice::query()->where('company_id', $companyId)->where('status', Invoice::ISSUED)->whereNotNull('number')->whereBetween('issued_on', [$from, $to])
            ->orderBy('issued_on')->orderBy('number')->get(['id', 'number', 'kind', 'issued_on', 'bill_to']);
        if ($docs->isEmpty()) {
            return [];
        }
        $lines = InvoiceLine::query()->whereIn('invoice_id', $docs->pluck('id')->all())->where('kind', 'item')->get(['invoice_id', 'vat_code', 'net_minor', 'vat_minor'])->groupBy('invoice_id');
        $out = [];
        foreach ($docs as $d) {
            $sign = $d->kind === Invoice::CREDIT_NOTE ? -1 : 1;
            $sum = ['standard_net_minor' => 0, 'standard_vat_minor' => 0, 'zero_net_minor' => 0, 'exempt_net_minor' => 0];
            foreach ($lines[$d->id] ?? [] as $l) {
                match ($l->vat_code) {
                    'standard' => [$sum['standard_net_minor'] += $sign * $l->net_minor, $sum['standard_vat_minor'] += $sign * $l->vat_minor],
                    'zero' => $sum['zero_net_minor'] += $sign * $l->net_minor,
                    default => $sum['exempt_net_minor'] += $sign * $l->net_minor,
                };
            }
            $out[] = ['id' => $d->id, 'number' => (string) $d->number, 'kind' => $d->kind, 'issued_on' => $d->issued_on->toDateString(),
                'client' => isset($d->bill_to['name']) && is_string($d->bill_to['name']) ? $d->bill_to['name'] : null, ...$sum];
        }

        return $out;
    }

    public function importInvoice(string $companyId, array $doc): string
    {
        return $this->imported->import($companyId, $doc);
    }

    public function issuedWithNumber(string $companyId, string $number, int $totalMinor): ?string
    {
        $id = Invoice::query()->where('company_id', $companyId)->where('kind', Invoice::INVOICE)->where('status', Invoice::ISSUED)
            ->where('number', $number)->where('total_minor', $totalMinor)->value('id');

        return is_string($id) ? $id : null;
    }

    public function recordSyncedPayment(string $invoiceId, int $amountMinor, string $receivedOn, ?string $reference, string $source): ?string
    {
        $invoice = Invoice::query()->find($invoiceId);
        if (! $invoice instanceof Invoice) {
            return null;
        }

        return $this->payments->recordFromSync($invoice, $amountMinor, $receivedOn, $reference, 'Recorded in '.$source);
    }

    public function owed(string $invoiceId): int
    {
        $invoice = Invoice::query()->find($invoiceId);

        return $invoice instanceof Invoice ? Payments::balance($invoice) : 0;
    }

    public function invoicesBetween(string $companyId, string $from, string $to): array
    {
        return array_values(Invoice::query()->where('company_id', $companyId)->where('kind', Invoice::INVOICE)->where('status', Invoice::ISSUED)->whereNotNull('number')
            ->whereBetween('issued_on', [$from, $to])->orderBy('issued_on')->get(['id', 'number', 'issued_on', 'total_minor'])
            ->map(static fn (Invoice $i): array => ['id' => $i->id, 'number' => (string) $i->number, 'issued_on' => $i->issued_on->toDateString(), 'total_minor' => $i->total_minor])->all());
    }
}
