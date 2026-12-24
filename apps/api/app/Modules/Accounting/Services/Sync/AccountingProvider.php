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
 */
interface AccountingProvider
{
    public function key(): string;

    /** The name people know it by, e.g. "Xero". */
    public function name(): string;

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

    /** @return list<array{id: string, name: string}> the organisations this sign-in can reach */
    public function organisations(string $accessToken): array;

    /** @return array{sales: list<array{code: string, name: string}>, bank: list<array{id: string, name: string}>} */
    public function accounts(SyncSession $session): array;

    /** The contact's id there: found by name, or made. */
    public function contact(SyncSession $session, string $name, ?string $email): string;

    /** An invoice already there with this number and total (captured in both systems before syncing). */
    public function findInvoice(SyncSession $session, string $number, int $totalMinor): ?string;

    /** @param  Outgoing  $invoice */
    public function createInvoice(SyncSession $session, array $invoice, string $salesAccount, string $idempotencyKey): string;

    /** @param  Outgoing  $creditNote */
    public function createCreditNote(SyncSession $session, array $creditNote, string $salesAccount, string $idempotencyKey): string;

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
}
