<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Services;

use App\Modules\Purchasing\Contracts\PurchaseDocuments;
use App\Modules\Purchasing\Models\Supplier;
use App\Modules\Purchasing\Models\SupplierInvoice;

/** Confirmed supplier invoices and suppliers as the books need them (Sprint 32C). */
final class PurchaseDocumentsService implements PurchaseDocuments
{
    public function confirmedSince(string $companyId, string $from): array
    {
        return array_values(SupplierInvoice::query()->where('company_id', $companyId)->where('status', SupplierInvoice::CONFIRMED)
            ->whereNotNull('invoice_date')->where('invoice_date', '>=', $from)->orderBy('invoice_date')->get()
            ->map(self::present(...))->all());
    }

    public function document(string $invoiceId): ?array
    {
        $i = SupplierInvoice::query()->find($invoiceId);

        return $i instanceof SupplierInvoice && $i->status === SupplierInvoice::CONFIRMED && $i->invoice_date !== null ? self::present($i) : null;
    }

    /** @return array{id: string, supplier_id: string|null, supplier: string|null, invoice_number: string|null, invoice_date: string, due_date: string|null, net_minor: int, vat_minor: int, total_minor: int} */
    private static function present(SupplierInvoice $i): array
    {
        return [
            'id' => $i->id, 'supplier_id' => $i->supplier_id, 'supplier' => $i->supplier_name, 'invoice_number' => $i->invoice_number,
            'invoice_date' => (string) $i->invoice_date?->toDateString(), 'due_date' => $i->due_date?->toDateString(), 'net_minor' => $i->subtotal_minor, 'vat_minor' => $i->vat_minor, 'total_minor' => $i->total_minor,
        ];
    }

    public function suppliers(string $companyId): array
    {
        return array_values(Supplier::query()->where('archived', false)->whereJsonContains('company_ids', $companyId)->orderBy('name')->get(['id', 'name'])
            ->map(static fn (Supplier $s): array => ['id' => $s->id, 'name' => $s->name])->all());
    }
}
