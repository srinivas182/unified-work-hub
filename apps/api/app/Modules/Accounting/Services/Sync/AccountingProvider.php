<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Services\Sync;

/**
 * One other accounting system (Sprint 36A, ADR-0099). The sync engine talks
 * to Xero, Sage and QuickBooks only through this, in plain shapes.
 *
 * @phpstan-type Keys array{client_id: string, client_secret: string}
 * @phpstan-type Tokens array{access_token: string, refresh_token: string}
 * @phpstan-type Line array{description: string, net_minor: int, vat_minor: int, vat_code: string}
 * @phpstan-type RemoteInvoice array{id: string, number: string, status: string, date: string, due_date: string|null, contact_name: string, contact_email: string|null, reference: string|null, total_minor: int, lines: list<Line>}
 * @phpstan-type RemotePayment array{id: string, invoice_id: string, amount_minor: int, date: string, reference: string|null, deleted: bool}
 * @phpstan-type Outgoing array{number: string, date: string, due_date: string|null, contact_id: string, reference: string|null, lines: list<Line>}
 * @phpstan-type TaxCodes array{standard: string, zero: string, exempt: string}
 * @phpstan-type Setup array{sales_account: string, tax_codes: TaxCodes}
 * @phpstan-type OpenInvoice array{id: string, number: string, status: string, date: string, due_date: string|null, contact_name: string, contact_email: string|null, reference: string|null, total_minor: int, lines: list<Line>, due_minor: int}
 * @phpstan-type Summary array{id: string, number: string, date: string, total_minor: int}
 * @phpstan-type BalanceRow array{code: string, name: string, amount_minor: int}
 */
interface AccountingProvider
{
    public function key(): string;

    /** The name people know it by, e.g. "Xero". */
    public function name(): string;

    /** Signs in on the system's own page (OAuth); otherwise with a username and password ({@see login()}). */
    public function usesSignInPage(): bool;

    /**
     * Check a username and password and return what to keep (encrypted) to sign in later. Only for systems without a sign-in page.
     *
     * @param  Keys  $keys
     */
    public function login(array $keys, string $username, string $password): string;

    /** @param  Keys  $keys */
    public function authorizeUrl(array $keys, string $redirectUri, string $state, string $codeChallenge): string;

    /**
     * @param  Keys  $keys
     * @return Tokens
     */
    public function exchange(array $keys, string $code, string $redirectUri, string $verifier): array;

    /**
     * @param  Keys  $keys
     * @return Tokens
     */
    public function refresh(array $keys, string $refreshToken): array;

    /**
     * The organisations this sign-in can reach. The session's tenant may hold a hint from the sign-in (QuickBooks' company id).
     *
     * @return list<array{id: string, name: string}>
     */
    public function organisations(SyncSession $session): array;

    /**
     * The other system's codes for standard-rated (15%), zero-rated and exempt sales.
     *
     * @return TaxCodes
     */
    public function taxCodes(SyncSession $session): array;

    /** @return array{sales: list<array{code: string, name: string}>, bank: list<array{id: string, name: string}>} */
    public function accounts(SyncSession $session): array;

    /** The contact's id there: found by name, or made. */
    public function contact(SyncSession $session, string $name, ?string $email): string;

    /** An invoice already there with this number and total (captured in both systems before syncing). */
    public function findInvoice(SyncSession $session, string $number, int $totalMinor): ?string;

    /**
     * @param  Outgoing  $invoice
     * @param  Setup  $setup
     */
    public function createInvoice(SyncSession $session, array $invoice, array $setup, string $idempotencyKey): string;

    /**
     * @param  Outgoing  $creditNote
     * @param  Setup  $setup
     */
    public function createCreditNote(SyncSession $session, array $creditNote, array $setup, string $idempotencyKey): string;

    public function createPayment(SyncSession $session, string $invoiceId, string $bankAccount, int $amountMinor, string $date, ?string $reference, string $idempotencyKey): string;

    /**
     * Sales invoices changed since a time (or all), one page at a time; an empty page means the end.
     *
     * @return list<RemoteInvoice>
     */
    public function invoices(SyncSession $session, ?\DateTimeInterface $since, int $page): array;

    /**
     * Payments on sales invoices changed since a time (or all), one page at a time.
     *
     * @return list<RemotePayment>
     */
    public function payments(SyncSession $session, ?\DateTimeInterface $since, int $page): array;

    /* Moving over (Sprint 36C). */

    /**
     * Customers, one page at a time; an empty page means the end.
     *
     * @return list<array{name: string, email: string|null}>
     */
    public function customers(SyncSession $session, int $page): array;

    /**
     * Sales invoices dated before a day that still have something owed, one page at a time.
     *
     * @return list<OpenInvoice>
     */
    public function openInvoices(SyncSession $session, string $before, int $page): array;

    /**
     * Issued sales invoices dated in a period (not drafts or voided), one page at a time.
     *
     * @return list<Summary>
     */
    public function invoicesBetween(SyncSession $session, string $from, string $to, int $page): array;

    /**
     * Each account's balance at the end of a day, debit positive; null when the system can't give it (bring a file instead).
     *
     * @return list<BalanceRow>|null
     */
    public function trialBalance(SyncSession $session, string $asAt): ?array;
}
