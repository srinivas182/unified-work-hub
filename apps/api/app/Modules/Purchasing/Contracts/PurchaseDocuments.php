<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Contracts;

/** Confirmed supplier invoices and suppliers, for the books (Sprint 32C). Call inside the workspace. */
interface PurchaseDocuments
{
    /**
     * Supplier invoices confirmed for the company, dated on or after a date, oldest first.
     *
     * @return list<array{id: string, supplier_id: string|null, supplier: string|null, invoice_number: string|null, invoice_date: string, due_date: string|null, net_minor: int, vat_minor: int, total_minor: int}>
     */
    public function confirmedSince(string $companyId, string $from): array;

    /**
     * One confirmed supplier invoice; null if it isn't confirmed (or isn't there).
     *
     * @return array{id: string, supplier_id: string|null, supplier: string|null, invoice_number: string|null, invoice_date: string, due_date: string|null, net_minor: int, vat_minor: int, total_minor: int}|null
     */
    public function document(string $invoiceId): ?array;

    /**
     * The company's suppliers, for choosing where each supplier's costs land.
     *
     * @return list<array{id: string, name: string}>
     */
    public function suppliers(string $companyId): array;
}
