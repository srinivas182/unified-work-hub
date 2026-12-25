<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

/**
 * Issued invoices, credit notes and payments, for the books (Sprint 32C).
 * Amounts on credit notes are negative. Call inside the workspace.
 */
interface SalesDocuments
{
    /**
     * One issued invoice or credit note with its lines; null if it isn't issued (or isn't there).
     *
     * @return array{id: string, company_id: string, kind: string, number: string, issued_on: string, due_on: string|null, client_id: string|null, client: string|null, net_minor: int, vat_minor: int, total_minor: int, lines: list<array{item_id: string|null, description: string, net_minor: int, vat_minor: int}>}|null
     */
    public function document(string $invoiceId): ?array;

    /**
     * The PDF of an issued invoice or credit note, as the client gets it, for saving a copy elsewhere (Sprint 45C); null if it isn't issued.
     *
     * @return array{name: string, bytes: string}|null
     */
    public function issuedPdf(string $invoiceId): ?array;

    /**
     * Ids of invoices and credit notes issued on or after a date, oldest first.
     *
     * @return list<string>
     */
    public function issuedSince(string $companyId, string $from): array;

    /**
     * Payments received on or after a date.
     *
     * @return list<array{id: string, invoice_id: string, invoice_number: string|null, client_id: string|null, amount_minor: int, method: string, received_on: string}>
     */
    public function paymentsSince(string $companyId, string $from): array;

    /**
     * The company's saved items, for choosing where each item's income lands.
     *
     * @return list<array{id: string, name: string}>
     */
    public function items(string $companyId): array;

    /**
     * Issued invoices with something still owed, oldest first (Sprint 33B: matching bank lines).
     *
     * @return list<array{id: string, number: string, client: string|null, issued_on: string, owed_minor: int}>
     */
    public function openInvoices(string $companyId): array;

    /**
     * Record money received by EFT against an issued invoice, as the person signed in; returns the payment id.
     * Refused (problem details) if the person can't record payments or it's more than is owed.
     */
    public function recordPayment(string $invoiceId, int $amountMinor, string $receivedOn, ?string $reference): string;

    /** Remove a payment recorded by hand (undoing a bank match). */
    public function removePayment(string $paymentId): void;

    /**
     * What each client owed at the end of a date (Sprint 34A): issued invoices less credit notes and payments up to
     * that date, and credit notes not against an invoice as negative items. Only items not fully settled.
     *
     * @return list<array{id: string, number: string, kind: string, client_id: string|null, client: string|null, issued_on: string, due_on: string, total_minor: int, owed_minor: int}>
     */
    public function receivablesAsAt(string $companyId, string $asAt): array;

    /**
     * Issued invoices and credit notes in a period, with their amounts by VAT code, for the VAT201 (Sprint 34B).
     * Credit notes are negative. "none" (not registered) counts with exempt.
     *
     * @return list<array{id: string, number: string, kind: string, issued_on: string, client: string|null, standard_net_minor: int, standard_vat_minor: int, zero_net_minor: int, exempt_net_minor: int}>
     */
    public function vatSupplies(string $companyId, string $from, string $to): array;

    /**
     * Bring in an invoice issued in another accounting system (Sprint 36A): issued straight away with its own number
     * (with the system's name added if this company already used it) and amounts, posted to the books. System use.
     *
     * @param  array{number: string, issued_on: string, due_on: string|null, client_name: string, client_email: string|null, reference: string|null, source: string,
     *               lines: list<array{description: string, net_minor: int, vat_minor: int, vat_code: string}>}  $doc
     */
    public function importInvoice(string $companyId, array $doc): string;

    /** The issued invoice with this number and total, if there is one (to recognise one captured in both systems). */
    public function issuedWithNumber(string $companyId, string $number, int $totalMinor): ?string;

    /**
     * Record a payment that was captured in another accounting system against an issued invoice (Sprint 36A). System use.
     * Returns null when nothing is owed any more (the payment is already here).
     */
    public function recordSyncedPayment(string $invoiceId, int $amountMinor, string $receivedOn, ?string $reference, string $source): ?string;

    /** How much is still owed on an issued invoice. */
    public function owed(string $invoiceId): int;

    /**
     * Issued invoices (not credit notes) dated in a period, for comparing with another system (Sprint 36C).
     *
     * @return list<array{id: string, number: string, issued_on: string, total_minor: int}>
     */
    public function invoicesBetween(string $companyId, string $from, string $to): array;
}
