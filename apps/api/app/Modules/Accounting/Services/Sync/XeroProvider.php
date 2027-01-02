<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Services\Sync;

use App\Support\Dates\SaDate;
use App\Support\Http\ProblemException;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Xero's Accounting API (Sprint 36A). Uses Xero's granular scopes (required
 * for apps made from 2 March 2026), an Idempotency-Key on every create so a
 * retry never makes a second invoice or payment, and If-Modified-Since to
 * fetch only what changed.
 *
 * @phpstan-import-type Keys from AccountingProvider
 * @phpstan-import-type Tokens from AccountingProvider
 * @phpstan-import-type Line from AccountingProvider
 * @phpstan-import-type RemoteInvoice from AccountingProvider
 * @phpstan-import-type RemotePayment from AccountingProvider
 * @phpstan-import-type Outgoing from AccountingProvider
 * @phpstan-import-type TaxCodes from AccountingProvider
 * @phpstan-import-type Setup from AccountingProvider
 * @phpstan-import-type OpenInvoice from AccountingProvider
 * @phpstan-import-type Summary from AccountingProvider
 * @phpstan-import-type BalanceRow from AccountingProvider
 */
final class XeroProvider implements AccountingProvider
{
    public const AUTHORIZE_URL = 'https://login.xero.com/identity/connect/authorize';

    public const TOKEN_URL = 'https://identity.xero.com/connect/token';

    public const CONNECTIONS_URL = 'https://api.xero.com/connections';

    public const API = 'https://api.xero.com/api.xro/2.0/';

    public const SCOPES = 'openid profile email offline_access accounting.contacts accounting.settings.read accounting.invoices accounting.payments accounting.reports.trialbalance.read';

    public function key(): string
    {
        return 'xero';
    }

    public function name(): string
    {
        return 'Xero';
    }

    public function usesSignInPage(): bool
    {
        return true;
    }

    public function login(array $keys, string $username, string $password): string
    {
        throw new ProblemException(409, 'sync-sign-in-page', 'Sign in on Xero’s page', 'Xero is connected by signing in on Xero’s own page.');
    }

    /** Xero's South African tax types (checked on the first live run). */
    public function taxCodes(SyncSession $session): array
    {
        return ['standard' => 'OUTPUT', 'zero' => 'ZERORATEDOUTPUT', 'exempt' => 'EXEMPTOUTPUT'];
    }

    public function authorizeUrl(array $keys, string $redirectUri, string $state, string $codeChallenge): string
    {
        return self::AUTHORIZE_URL.'?'.http_build_query([
            'response_type' => 'code', 'client_id' => $keys['client_id'], 'redirect_uri' => $redirectUri, 'scope' => self::SCOPES,
            'state' => $state, 'code_challenge' => $codeChallenge, 'code_challenge_method' => 'S256',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public function exchange(array $keys, string $code, string $redirectUri, string $verifier): array
    {
        return $this->token($keys, ['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $redirectUri, 'code_verifier' => $verifier]);
    }

    public function refresh(array $keys, string $refreshToken): array
    {
        return $this->token($keys, ['grant_type' => 'refresh_token', 'refresh_token' => $refreshToken]);
    }

    public function organisations(SyncSession $session): array
    {
        $response = $this->send(fn () => $this->http()->withToken($session->accessToken)->get(self::CONNECTIONS_URL));
        $out = [];
        foreach ((array) $response->json() as $c) {
            if (is_array($c) && is_string($c['tenantId'] ?? null) && ($c['tenantType'] ?? 'ORGANISATION') === 'ORGANISATION') {
                $out[] = ['id' => $c['tenantId'], 'name' => is_string($c['tenantName'] ?? null) ? $c['tenantName'] : 'Xero organisation'];
            }
        }

        return $out;
    }

    public function accounts(SyncSession $session): array
    {
        $response = $this->send(fn () => $this->api($session)->get(self::API.'Accounts', ['where' => 'Status=="ACTIVE"']));
        $sales = $bank = [];
        foreach ((array) $response->json('Accounts') as $a) {
            if (! is_array($a)) {
                continue;
            }
            $type = (string) ($a['Type'] ?? '');
            $name = (string) ($a['Name'] ?? '');
            if (in_array($type, ['REVENUE', 'SALES', 'OTHERINCOME'], true) && is_string($a['Code'] ?? null) && $a['Code'] !== '') {
                $sales[] = ['code' => $a['Code'], 'name' => $a['Code'].' · '.$name];
            } elseif ($type === 'BANK' && is_string($a['AccountID'] ?? null)) {
                $bank[] = ['id' => $a['AccountID'], 'name' => $name];
            }
        }

        return ['sales' => $sales, 'bank' => $bank];
    }

    public function contact(SyncSession $session, string $name, ?string $email): string
    {
        $name = mb_substr(trim($name) !== '' ? trim($name) : 'Customer', 0, 255);
        $found = $this->send(fn () => $this->api($session)->get(self::API.'Contacts', ['where' => 'Name=="'.str_replace(['\\', '"'], ['\\\\', '\\"'], $name).'"']));
        $id = $found->json('Contacts.0.ContactID');
        if (is_string($id)) {
            return $id;
        }
        $made = $this->send(fn () => $this->api($session)->put(self::API.'Contacts', ['Contacts' => [array_filter(['Name' => $name, 'EmailAddress' => $email])]]));

        return $this->idFrom($made, 'Contacts.0.ContactID');
    }

    public function findInvoice(SyncSession $session, string $number, int $totalMinor): ?string
    {
        $response = $this->send(fn () => $this->api($session)->get(self::API.'Invoices', ['InvoiceNumbers' => $number, 'where' => 'Type=="ACCREC"']));
        foreach ((array) $response->json('Invoices') as $i) {
            if (is_array($i) && ($i['InvoiceNumber'] ?? null) === $number && self::minor($i['Total'] ?? 0) === $totalMinor
                && ! in_array($i['Status'] ?? '', ['VOIDED', 'DELETED'], true) && is_string($i['InvoiceID'] ?? null)) {
                return $i['InvoiceID'];
            }
        }

        return null;
    }

    public function createInvoice(SyncSession $session, array $invoice, array $setup, string $idempotencyKey): string
    {
        $body = ['Invoices' => [array_filter([
            'Type' => 'ACCREC', 'Contact' => ['ContactID' => $invoice['contact_id']], 'InvoiceNumber' => $invoice['number'], 'Reference' => $invoice['reference'],
            'Date' => $invoice['date'], 'DueDate' => $invoice['due_date'] ?? $invoice['date'], 'Status' => 'AUTHORISED', 'LineAmountTypes' => 'Exclusive',
            'LineItems' => $this->lineItems($invoice['lines'], $setup),
        ], static fn ($v): bool => $v !== null)]];
        $response = $this->send(fn () => $this->api($session)->withHeaders(['Idempotency-Key' => $idempotencyKey])->put(self::API.'Invoices', $body));

        return $this->idFrom($response, 'Invoices.0.InvoiceID');
    }

    public function createCreditNote(SyncSession $session, array $creditNote, array $setup, string $idempotencyKey): string
    {
        $body = ['CreditNotes' => [array_filter([
            'Type' => 'ACCRECCREDIT', 'Contact' => ['ContactID' => $creditNote['contact_id']], 'CreditNoteNumber' => $creditNote['number'], 'Reference' => $creditNote['reference'],
            'Date' => $creditNote['date'], 'Status' => 'AUTHORISED', 'LineAmountTypes' => 'Exclusive', 'LineItems' => $this->lineItems($creditNote['lines'], $setup),
        ], static fn ($v): bool => $v !== null)]];
        $response = $this->send(fn () => $this->api($session)->withHeaders(['Idempotency-Key' => $idempotencyKey])->put(self::API.'CreditNotes', $body));

        return $this->idFrom($response, 'CreditNotes.0.CreditNoteID');
    }

    public function createPayment(SyncSession $session, string $invoiceId, string $bankAccount, int $amountMinor, string $date, ?string $reference, string $idempotencyKey): string
    {
        $body = ['Payments' => [array_filter(['Invoice' => ['InvoiceID' => $invoiceId], 'Account' => ['AccountID' => $bankAccount], 'Date' => $date,
            'Amount' => round($amountMinor / 100, 2), 'Reference' => $reference], static fn ($v): bool => $v !== null)]];
        $response = $this->send(fn () => $this->api($session)->withHeaders(['Idempotency-Key' => $idempotencyKey])->put(self::API.'Payments', $body));

        return $this->idFrom($response, 'Payments.0.PaymentID');
    }

    public function invoices(SyncSession $session, ?\DateTimeInterface $since, int $page): array
    {
        $request = $this->api($session);
        if ($since !== null) {
            $request = $request->withHeaders(['If-Modified-Since' => CarbonImmutable::instance($since)->utc()->format('Y-m-d\TH:i:s')]);
        }
        $response = $this->send(fn () => $request->get(self::API.'Invoices', ['where' => 'Type=="ACCREC"', 'page' => $page, 'order' => 'UpdatedDateUTC ASC']));
        $out = [];
        foreach ((array) $response->json('Invoices') as $i) {
            if (is_array($i) && is_string($i['InvoiceID'] ?? null)) {
                $out[] = $this->invoiceFrom($i);
            }
        }

        return $out;
    }

    public function payments(SyncSession $session, ?\DateTimeInterface $since, int $page): array
    {
        $request = $this->api($session);
        if ($since !== null) {
            $request = $request->withHeaders(['If-Modified-Since' => CarbonImmutable::instance($since)->utc()->format('Y-m-d\TH:i:s')]);
        }
        $response = $this->send(fn () => $request->get(self::API.'Payments', ['where' => 'PaymentType=="ACCRECPAYMENT"', 'page' => $page, 'order' => 'UpdatedDateUTC ASC']));
        $out = [];
        foreach ((array) $response->json('Payments') as $p) {
            if (! is_array($p) || ! is_string($p['PaymentID'] ?? null) || ! is_array($p['Invoice'] ?? null) || ! is_string($p['Invoice']['InvoiceID'] ?? null)) {
                continue;
            }
            $out[] = ['id' => $p['PaymentID'], 'invoice_id' => $p['Invoice']['InvoiceID'], 'amount_minor' => self::minor($p['Amount'] ?? 0),
                'date' => self::date($p['Date'] ?? null) ?? SaDate::todayImmutable()->toDateString(),
                'reference' => is_string($p['Reference'] ?? null) && $p['Reference'] !== '' ? $p['Reference'] : null, 'deleted' => ($p['Status'] ?? '') === 'DELETED'];
        }

        return $out;
    }

    public function customers(SyncSession $session, int $page): array
    {
        $response = $this->send(fn () => $this->api($session)->get(self::API.'Contacts', ['where' => 'IsCustomer==true', 'page' => $page]));
        $out = [];
        foreach ((array) $response->json('Contacts') as $c) {
            if (is_array($c) && is_string($c['Name'] ?? null) && trim($c['Name']) !== '') {
                $out[] = ['name' => trim($c['Name']), 'email' => is_string($c['EmailAddress'] ?? null) && $c['EmailAddress'] !== '' ? $c['EmailAddress'] : null];
            }
        }

        return $out;
    }

    public function openInvoices(SyncSession $session, string $before, int $page): array
    {
        $response = $this->send(fn () => $this->api($session)->get(self::API.'Invoices', ['where' => 'Type=="ACCREC" AND Status=="AUTHORISED" AND Date<'.self::xeroDate($before), 'page' => $page]));
        $out = [];
        foreach ((array) $response->json('Invoices') as $i) {
            if (is_array($i) && is_string($i['InvoiceID'] ?? null) && self::minor($i['AmountDue'] ?? 0) > 0) {
                $out[] = [...$this->invoiceFrom($i), 'due_minor' => self::minor($i['AmountDue'])];
            }
        }

        return $out;
    }

    public function invoicesBetween(SyncSession $session, string $from, string $to, int $page): array
    {
        $where = 'Type=="ACCREC" AND (Status=="AUTHORISED" OR Status=="PAID") AND Date>='.self::xeroDate($from).' AND Date<='.self::xeroDate($to);
        $response = $this->send(fn () => $this->api($session)->get(self::API.'Invoices', ['where' => $where, 'page' => $page, 'summaryOnly' => 'true']));
        $out = [];
        foreach ((array) $response->json('Invoices') as $i) {
            if (is_array($i) && is_string($i['InvoiceID'] ?? null)) {
                $out[] = ['id' => $i['InvoiceID'], 'number' => (string) ($i['InvoiceNumber'] ?? ''), 'date' => self::date($i['DateString'] ?? $i['Date'] ?? null) ?? $from, 'total_minor' => self::minor($i['Total'] ?? 0)];
            }
        }

        return $out;
    }

    /**
     * Xero's trial balance: each account's year-to-date debit or credit, its code from "Name (code)".
     *
     * @return list<array{code: string, name: string, amount_minor: int}>
     */
    public function trialBalance(SyncSession $session, string $asAt): array
    {
        $response = $this->send(fn () => $this->api($session)->get(self::API.'Reports/TrialBalance', ['date' => $asAt]));
        $out = [];
        foreach ((array) $response->json('Reports.0.Rows') as $section) {
            foreach ((array) (is_array($section) ? ($section['Rows'] ?? []) : []) as $row) {
                if (! is_array($row) || ($row['RowType'] ?? '') !== 'Row' || ! is_array($row['Cells'] ?? null) || count($row['Cells']) < 5) {
                    continue;
                }
                $label = (string) ($row['Cells'][0]['Value'] ?? '');
                $code = preg_match('/\(([^()]+)\)\s*$/', $label, $m) === 1 ? trim($m[1]) : '';
                $name = trim((string) preg_replace('/\s*\([^()]+\)\s*$/', '', $label));
                $amount = self::minor($row['Cells'][3]['Value'] ?? 0) - self::minor($row['Cells'][4]['Value'] ?? 0);
                if ($name !== '' && $amount !== 0) {
                    $out[] = ['code' => $code, 'name' => $name, 'amount_minor' => $amount];
                }
            }
        }

        return $out;
    }

    private static function xeroDate(string $date): string
    {
        [$y, $m, $d] = explode('-', $date);

        return 'DateTime('.(int) $y.','.(int) $m.','.(int) $d.')';
    }

    /**
     * @param  array<string, mixed>  $i
     * @return RemoteInvoice
     */
    private function invoiceFrom(array $i): array
    {
        $inclusive = ($i['LineAmountTypes'] ?? 'Exclusive') === 'Inclusive';
        $lines = [];
        foreach ((array) ($i['LineItems'] ?? []) as $l) {
            if (! is_array($l)) {
                continue;
            }
            $vat = self::minor($l['TaxAmount'] ?? 0);
            $amount = self::minor($l['LineAmount'] ?? 0);
            $tax = (string) ($l['TaxType'] ?? '');
            $lines[] = ['description' => mb_substr((string) ($l['Description'] ?? ''), 0, 500), 'net_minor' => $inclusive ? $amount - $vat : $amount, 'vat_minor' => $vat,
                'vat_code' => $vat !== 0 ? 'standard' : (str_contains($tax, 'ZERO') ? 'zero' : 'exempt')];
        }

        return [
            'id' => (string) $i['InvoiceID'], 'number' => (string) ($i['InvoiceNumber'] ?? ''), 'status' => self::status((string) ($i['Status'] ?? '')),
            'date' => self::date($i['DateString'] ?? $i['Date'] ?? null) ?? SaDate::todayImmutable()->toDateString(),
            'due_date' => self::date($i['DueDateString'] ?? $i['DueDate'] ?? null),
            'contact_name' => is_array($i['Contact'] ?? null) ? (string) ($i['Contact']['Name'] ?? 'Customer') : 'Customer',
            'contact_email' => is_array($i['Contact'] ?? null) && is_string($i['Contact']['EmailAddress'] ?? null) && $i['Contact']['EmailAddress'] !== '' ? $i['Contact']['EmailAddress'] : null,
            'reference' => is_string($i['Reference'] ?? null) && $i['Reference'] !== '' ? $i['Reference'] : null,
            'total_minor' => self::minor($i['Total'] ?? 0), 'lines' => $lines,
        ];
    }

    /**
     * @param  list<Line>  $lines
     * @param  Setup  $setup
     * @return list<array<string, mixed>>
     */
    private function lineItems(array $lines, array $setup): array
    {
        return array_map(static fn (array $l): array => ['Description' => $l['description'] !== '' ? $l['description'] : 'Item', 'Quantity' => 1,
            'UnitAmount' => round(abs($l['net_minor']) / 100, 2), 'AccountCode' => $setup['sales_account'], 'TaxType' => $setup['tax_codes'][$l['vat_code']] ?? $setup['tax_codes']['standard'],
            'TaxAmount' => round(abs($l['vat_minor']) / 100, 2)], $lines);
    }

    /** Xero's status in our words: draft, open, paid or void. */
    private static function status(string $status): string
    {
        return match ($status) {
            'AUTHORISED' => 'open', 'PAID' => 'paid', 'VOIDED', 'DELETED' => 'void', default => 'draft',
        };
    }

    /** "2026-04-01T00:00:00" or "/Date(1775001600000+0000)/" to a date. */
    public static function date(mixed $value): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }
        if (preg_match('#/Date\((-?\d+)([+-]\d{4})?\)/#', $value, $m) === 1) {
            return CarbonImmutable::createFromTimestampMs((int) $m[1], 'UTC')->toDateString();
        }

        return preg_match('/^\d{4}-\d{2}-\d{2}/', $value) === 1 ? substr($value, 0, 10) : null;
    }

    public static function minor(mixed $value): int
    {
        return is_numeric($value) ? (int) round((float) $value * 100) : 0;
    }

    private function api(SyncSession $session): PendingRequest
    {
        return $this->http()->withToken($session->accessToken)->withHeaders(['xero-tenant-id' => $session->tenantId])->acceptJson();
    }

    private function http(): PendingRequest
    {
        return Http::timeout(20)->connectTimeout(5);
    }

    /**
     * @param  callable(): Response  $call
     */
    private function send(callable $call): Response
    {
        try {
            $response = $call();
        } catch (ConnectionException) {
            throw new ProblemException(503, 'sync-unreachable', 'Xero can’t be reached', 'We couldn’t reach Xero. We’ll try again shortly.');
        }
        if ($response->status() === 401 || $response->status() === 403) {
            throw new ProblemException(401, 'sync-reconnect', 'Sign in to Xero again', 'Xero asked you to sign in again. Choose “Reconnect”.');
        }
        if ($response->status() === 429) {
            throw new ProblemException(429, 'sync-busy', 'Xero asked us to slow down', 'Xero limits how often it can be asked. We’ll carry on in a few minutes.');
        }
        if ($response->status() === 400) {
            $messages = [];
            foreach ((array) ($response->json('Elements') ?? []) as $element) {
                foreach ((array) (is_array($element) ? ($element['ValidationErrors'] ?? []) : []) as $error) {
                    if (is_array($error) && is_string($error['Message'] ?? null)) {
                        $messages[] = $error['Message'];
                    }
                }
            }
            throw new SyncRefused($messages !== [] ? implode(' ', array_unique($messages)) : (is_string($response->json('Message')) ? $response->json('Message') : 'Xero refused it.'));
        }
        if (! $response->successful()) {
            throw new ProblemException(502, 'sync-error', 'Xero answered with an error', 'Xero answered with an error ('.$response->status().'). We’ll try again shortly.');
        }

        return $response;
    }

    private function idFrom(Response $response, string $path): string
    {
        $id = $response->json($path);
        if (! is_string($id) || $id === '') {
            throw new ProblemException(502, 'sync-error', 'Xero answered with an error', 'Xero didn’t say what it saved. We’ll check again on the next sync.');
        }

        return $id;
    }

    /**
     * @param  Keys  $keys
     * @param  array<string, string>  $grant
     * @return Tokens
     */
    private function token(array $keys, array $grant): array
    {
        try {
            $response = $this->http()->asForm()->withBasicAuth($keys['client_id'], $keys['client_secret'])->post(self::TOKEN_URL, $grant);
        } catch (ConnectionException) {
            throw new ProblemException(503, 'sync-unreachable', 'Xero can’t be reached', 'We couldn’t reach Xero. Try again shortly.');
        }
        if (in_array($response->status(), [400, 401], true)) {
            throw new ProblemException(401, 'sync-reconnect', 'Sign in to Xero again', 'Xero asked you to sign in again. Choose “Reconnect”.');
        }
        $access = $response->json('access_token');
        $refresh = $response->json('refresh_token');
        if (! $response->successful() || ! is_string($access) || ! is_string($refresh)) {
            throw new ProblemException(502, 'sync-error', 'Xero answered with an error', 'Xero answered with an error ('.$response->status().'). Try again shortly.');
        }

        return ['access_token' => $access, 'refresh_token' => $refresh];
    }
}
