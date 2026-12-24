<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Contracts\SalesDocuments;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\InvoiceLine;
use App\Modules\Billing\Models\Item;
use App\Modules\Billing\Models\Payment;

/** Issued documents and payments as the books need them (Sprint 32C). Row-level security keeps it to the workspace. */
final class SalesDocumentsService implements SalesDocuments
{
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
            'issued_on' => $invoice->issued_on->toDateString(), 'client_id' => $invoice->client_id,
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
}
