<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Contracts;

/** Payments to suppliers, for the books (Sprint R3, ADR-0169). Call inside the workspace. */
interface SupplierPayments
{
    /**
     * A bank statement line matched in the books paid (part of) a confirmed supplier invoice.
     * The books have already posted it. Returns the payment id.
     */
    public function paidFromBank(string $invoiceId, int $amountMinor, string $paidOn, ?string $reference, string $bankLineId): string;

    /** The bank line's match was undone: its payment comes off the invoice again. */
    public function bankMatchUndone(string $bankLineId): void;

    /**
     * What was paid on each invoice outside bank-line matching (marked by hand or from a bank batch), on or before a date.
     *
     * @return array<string, int> invoice id => amount paid
     */
    public function paidOutsideBank(string $companyId, string $asAt): array;

    /**
     * Payments marked by hand or from a bank batch on or after a date, still standing, for posting what's missing.
     *
     * @return list<array{id: string, invoice_id: string, supplier_id: string|null, supplier: string|null, invoice_number: string|null, amount_minor: int, paid_on: string, reference: string|null}>
     */
    public function paymentsSince(string $companyId, string $from): array;
}
