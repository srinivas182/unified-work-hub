<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Contracts;

/** VAT a company paid on confirmed supplier invoices, for its VAT summary (Sprint 23C). */
interface InputVat
{
    /**
     * Confirmed supplier invoices dated in the period (call as the signed-in person, in the workspace).
     *
     * @return array{totals: array{net_minor: int, vat_minor: int, total_minor: int}, documents: list<array{id: string, supplier: string|null, supplier_vat_number: string|null, invoice_number: string|null, invoice_date: string, net_minor: int, vat_minor: int, total_minor: int}>}
     */
    public function forPeriod(string $companyId, string $from, string $to): array;
}
