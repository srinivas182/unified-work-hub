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
 * Sage Business Cloud Accounting, South African edition (Sprint 36B): its
 * own API v2.0.0, separate from Sage's v3.1 for the UK, Ireland and Canada.
 * Every call carries the group's API key and the Sage company id, and signs
 * in with the username and password of a Sage user (Basic authentication).
 * There is no idempotency key, so before creating an invoice the engine
 * always looks for one with the same number.
 *
 * @phpstan-import-type Keys from AccountingProvider
 * @phpstan-import-type Line from AccountingProvider
 * @phpstan-import-type Setup from AccountingProvider
 * @phpstan-import-type RemoteInvoice from AccountingProvider
 */
final class SageProvider implements AccountingProvider
{
    public const API = 'https://accounting.sageone.co.za/api/2.0.0/';

    private const PAGE = 100;

    public function key(): string
    {
        return 'sage';
    }

    public function name(): string
    {
        return 'Sage';
    }

    public function usesSignInPage(): bool
    {
        return false;
    }

    public function login(array $keys, string $username, string $password): string
    {
        $stored = json_encode(['u' => $username, 'p' => $password], JSON_THROW_ON_ERROR);
        $companies = $this->organisations(new SyncSession($stored, '', $keys));
        if ($companies === []) {
            throw new ProblemException(422, 'sync-no-organisation', 'No Sage company found', 'This Sage user has no companies. Sign in with a user that has access to the company.');
        }

        return $stored;
    }

    public function authorizeUrl(array $keys, string $redirectUri, string $state, string $codeChallenge): string
    {
        throw new ProblemException(409, 'sync-login', 'Sign in with your Sage user', 'Sage is connected with the email address and password of a Sage user.');
    }

    public function exchange(array $keys, string $code, string $redirectUri, string $verifier): array
    {
        throw new ProblemException(409, 'sync-login', 'Sign in with your Sage user', 'Sage is connected with the email address and password of a Sage user.');
    }

    /** Sage keeps no tokens: the stored sign-in is used as it is. */
    public function refresh(array $keys, string $refreshToken): array
    {
        return ['access_token' => $refreshToken, 'refresh_token' => $refreshToken];
    }

    public function organisations(SyncSession $session): array
    {
        $out = [];
        foreach ($this->results($this->send(fn () => $this->api($session, false)->get(self::API.'Company/Get', $this->query($session, [], false)))) as $c) {
            if (isset($c['ID'])) {
                $out[] = ['id' => (string) $c['ID'], 'name' => (string) ($c['Name'] ?? 'Sage company')];
            }
        }

        return $out;
    }

    public function taxCodes(SyncSession $session): array
    {
        $types = $this->results($this->send(fn () => $this->api($session)->get(self::API.'TaxType/Get', $this->query($session))));
        $find = static function (callable $test) use ($types): ?string {
            foreach ($types as $t) {
                if ($test($t) && isset($t['ID'])) {
                    return (string) $t['ID'];
                }
            }

            return null;
        };
        $standard = $find(static fn (array $t): bool => (float) ($t['Percentage'] ?? 0) === 15.0) ?? (isset($types[0]['ID']) ? (string) $types[0]['ID'] : '1');
        $zero = $find(static fn (array $t): bool => (float) ($t['Percentage'] ?? 1) === 0.0 && str_contains(mb_strtolower((string) ($t['Name'] ?? '')), 'zero')) ?? $standard;

        return ['standard' => $standard, 'zero' => $zero, 'exempt' => $find(static fn (array $t): bool => str_contains(mb_strtolower((string) ($t['Name'] ?? '')), 'exempt')) ?? $zero];
    }

    public function accounts(SyncSession $session): array
    {
        $accounts = $this->results($this->send(fn () => $this->api($session)->get(self::API.'Account/Get', $this->query($session))));
        $banks = $this->results($this->send(fn () => $this->api($session)->get(self::API.'BankAccount/Get', $this->query($session))));
        $sales = array_filter($accounts, static function (array $a): bool {
            $category = mb_strtolower((string) ($a['Category']['Description'] ?? ''));

            return isset($a['ID']) && ($a['Active'] ?? true) !== false && (str_contains($category, 'sales') || str_contains($category, 'income'));
        });

        return [
            'sales' => array_values(array_map(static fn (array $a): array => ['code' => (string) $a['ID'], 'name' => (string) ($a['Name'] ?? 'Sales')], $sales)),
            'bank' => array_values(array_map(static fn (array $b): array => ['id' => (string) $b['ID'], 'name' => (string) ($b['Name'] ?? 'Bank')], array_filter($banks, static fn (array $b): bool => isset($b['ID'])))),
        ];
    }

    public function contact(SyncSession $session, string $name, ?string $email): string
    {
        $name = mb_substr(trim($name) !== '' ? trim($name) : 'Customer', 0, 100);
        $found = $this->results($this->send(fn () => $this->api($session)->get(self::API.'Customer/Get', $this->query($session, ['$filter' => "Name eq '".self::quote($name)."'"]))));
        if (isset($found[0]['ID'])) {
            return (string) $found[0]['ID'];
        }
        $made = $this->send(fn () => $this->api($session)->post(self::API.'Customer/Save?'.http_build_query($this->query($session)), array_filter(['Name' => $name, 'Email' => $email, 'Active' => true], static fn ($v): bool => $v !== null)));

        return $this->idFrom($made);
    }

    public function findInvoice(SyncSession $session, string $number, int $totalMinor): ?string
    {
        foreach ($this->results($this->send(fn () => $this->api($session)->get(self::API.'TaxInvoice/Get', $this->query($session, ['$filter' => "DocumentNumber eq '".self::quote($number)."'"])))) as $i) {
            if (XeroProvider::minor($i['Total'] ?? 0) === $totalMinor && isset($i['ID'])) {
                return (string) $i['ID'];
            }
        }

        return null;
    }

    public function createInvoice(SyncSession $session, array $invoice, array $setup, string $idempotencyKey): string
    {
        return $this->saveDocument($session, 'TaxInvoice', $invoice + ['due' => $invoice['due_date'] ?? $invoice['date']], $setup);
    }

    public function createCreditNote(SyncSession $session, array $creditNote, array $setup, string $idempotencyKey): string
    {
        return $this->saveDocument($session, 'CustomerReturn', $creditNote + ['due' => $creditNote['date']], $setup);
    }

    public function createPayment(SyncSession $session, string $invoiceId, string $bankAccount, int $amountMinor, string $date, ?string $reference, string $idempotencyKey): string
    {
        $invoice = $this->send(fn () => $this->api($session)->get(self::API.'TaxInvoice/Get/'.rawurlencode($invoiceId), $this->query($session)));
        $customer = $invoice->json('CustomerId');
        if (! is_int($customer) && ! is_string($customer)) {
            throw new SyncRefused('The invoice isn’t in Sage any more.');
        }
        $number = (string) ($invoice->json('DocumentNumber') ?? $reference ?? '');
        $response = $this->send(fn () => $this->api($session)->post(self::API.'CustomerReceipt/Save?'.http_build_query($this->query($session, ['useSystemDocumentNumber' => 'true'])), [
            'CustomerId' => $customer, 'BankAccountId' => is_numeric($bankAccount) ? (int) $bankAccount : $bankAccount, 'Date' => $date, 'Total' => round($amountMinor / 100, 2),
            'Reference' => mb_substr($number, 0, 100), 'Description' => mb_substr('Payment for '.$number, 0, 100),
        ]));

        return $this->idFrom($response);
    }

    public function invoices(SyncSession $session, ?\DateTimeInterface $since, int $page): array
    {
        $filter = $since !== null ? ['$filter' => "Modified ge datetime'".CarbonImmutable::instance($since)->utc()->format('Y-m-d\TH:i:s')."'"] : [];
        $rows = $this->results($this->send(fn () => $this->api($session)->get(self::API.'TaxInvoice/Get', $this->query($session, [...$filter, 'includeDetail' => 'true',
            'includeCustomerDetails' => 'true', '$orderby' => 'Modified', '$skip' => (string) (($page - 1) * self::PAGE), '$top' => (string) self::PAGE]))));
        $out = [];
        foreach ($rows as $i) {
            if (isset($i['ID'])) {
                $out[] = $this->invoiceFrom($i);
            }
        }

        return $out;
    }

    /**
     * Sage's receipts aren't tied to an invoice in the API, so a receipt counts for the invoice whose number is its reference.
     */
    public function payments(SyncSession $session, ?\DateTimeInterface $since, int $page): array
    {
        $filter = $since !== null ? ['$filter' => "Modified ge datetime'".CarbonImmutable::instance($since)->utc()->format('Y-m-d\TH:i:s')."'"] : [];
        $rows = $this->results($this->send(fn () => $this->api($session)->get(self::API.'CustomerReceipt/Get', $this->query($session, [...$filter, '$orderby' => 'Modified',
            '$skip' => (string) (($page - 1) * self::PAGE), '$top' => (string) self::PAGE]))));
        $out = [];
        $numbers = [];
        foreach ($rows as $r) {
            $reference = trim((string) ($r['Reference'] ?? ''));
            if (! isset($r['ID']) || $reference === '') {
                continue;
            }
            if (! array_key_exists($reference, $numbers)) {
                $found = $this->results($this->send(fn () => $this->api($session)->get(self::API.'TaxInvoice/Get', $this->query($session, ['$filter' => "DocumentNumber eq '".self::quote($reference)."'"]))));
                $numbers[$reference] = isset($found[0]['ID']) ? (string) $found[0]['ID'] : null;
            }
            if ($numbers[$reference] === null) {
                continue;
            }
            $out[] = ['id' => (string) $r['ID'], 'invoice_id' => $numbers[$reference], 'amount_minor' => XeroProvider::minor($r['Total'] ?? 0),
                'date' => XeroProvider::date($r['Date'] ?? null) ?? SaDate::todayImmutable()->toDateString(), 'reference' => $reference, 'deleted' => false];
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $i
     * @return RemoteInvoice
     */
    private function invoiceFrom(array $i): array
    {
        $inclusive = ($i['Inclusive'] ?? false) === true;
        $lines = [];
        foreach ((array) ($i['Lines'] ?? []) as $l) {
            if (! is_array($l)) {
                continue;
            }
            $vat = XeroProvider::minor($l['Tax'] ?? 0);
            $net = isset($l['Exclusive']) ? XeroProvider::minor($l['Exclusive']) : XeroProvider::minor($l['Total'] ?? 0) - ($inclusive ? $vat : 0);
            $lines[] = ['description' => mb_substr((string) ($l['Description'] ?? ''), 0, 500), 'net_minor' => $net, 'vat_minor' => $vat, 'vat_code' => $vat !== 0 ? 'standard' : 'zero'];
        }
        $total = XeroProvider::minor($i['Total'] ?? 0);

        return [
            'id' => (string) $i['ID'], 'number' => (string) ($i['DocumentNumber'] ?? ''),
            'status' => ($i['Status'] ?? '') === 'Cancelled' ? 'void' : (XeroProvider::minor($i['AmountDue'] ?? $total) === 0 ? 'paid' : 'open'),
            'date' => XeroProvider::date($i['Date'] ?? null) ?? SaDate::todayImmutable()->toDateString(), 'due_date' => XeroProvider::date($i['DueDate'] ?? null),
            'contact_name' => (string) ($i['CustomerName'] ?? $i['Customer']['Name'] ?? 'Customer'),
            'contact_email' => is_string($i['Customer']['Email'] ?? null) && $i['Customer']['Email'] !== '' ? $i['Customer']['Email'] : null,
            'reference' => is_string($i['Reference'] ?? null) && $i['Reference'] !== '' ? $i['Reference'] : null, 'total_minor' => $total, 'lines' => $lines,
        ];
    }

    public function customers(SyncSession $session, int $page): array
    {
        $rows = $this->results($this->send(fn () => $this->api($session)->get(self::API.'Customer/Get', $this->query($session, ['$skip' => (string) (($page - 1) * self::PAGE), '$top' => (string) self::PAGE]))));

        return array_values(array_map(static fn (array $c): array => ['name' => trim((string) ($c['Name'] ?? '')), 'email' => is_string($c['Email'] ?? null) && $c['Email'] !== '' ? $c['Email'] : null],
            array_filter($rows, static fn (array $c): bool => trim((string) ($c['Name'] ?? '')) !== '')));
    }

    public function openInvoices(SyncSession $session, string $before, int $page): array
    {
        $rows = $this->results($this->send(fn () => $this->api($session)->get(self::API.'TaxInvoice/Get', $this->query($session, ['$filter' => "AmountDue gt 0 and Date lt datetime'".$before."T00:00:00'",
            'includeDetail' => 'true', 'includeCustomerDetails' => 'true', '$skip' => (string) (($page - 1) * self::PAGE), '$top' => (string) self::PAGE]))));
        $out = [];
        foreach ($rows as $i) {
            if (isset($i['ID']) && XeroProvider::minor($i['AmountDue'] ?? 0) > 0) {
                $out[] = [...$this->invoiceFrom($i), 'due_minor' => XeroProvider::minor($i['AmountDue'])];
            }
        }

        return $out;
    }

    public function invoicesBetween(SyncSession $session, string $from, string $to, int $page): array
    {
        $rows = $this->results($this->send(fn () => $this->api($session)->get(self::API.'TaxInvoice/Get', $this->query($session, ['$filter' => "Date ge datetime'".$from."T00:00:00' and Date le datetime'".$to."T00:00:00'",
            '$skip' => (string) (($page - 1) * self::PAGE), '$top' => (string) self::PAGE]))));

        return array_values(array_map(static fn (array $i): array => ['id' => (string) $i['ID'], 'number' => (string) ($i['DocumentNumber'] ?? ''), 'date' => XeroProvider::date($i['Date'] ?? null) ?? $from,
            'total_minor' => XeroProvider::minor($i['Total'] ?? 0)], array_filter($rows, static fn (array $i): bool => isset($i['ID']) && ($i['Status'] ?? '') !== 'Cancelled')));
    }

    /** Sage (South Africa) has no trial balance in its API that we rely on: bring a file instead. */
    public function trialBalance(SyncSession $session, string $asAt): ?array
    {
        return null;
    }

    /**
     * @param  array{number: string, date: string, due: string|null, contact_id: string, reference: string|null, lines: list<Line>}  $doc
     * @param  Setup  $setup
     */
    private function saveDocument(SyncSession $session, string $service, array $doc, array $setup): string
    {
        $lines = array_map(static fn (array $l): array => [
            'SelectionId' => is_numeric($setup['sales_account']) ? (int) $setup['sales_account'] : $setup['sales_account'], 'LineType' => 1,
            'TaxTypeId' => (int) ($setup['tax_codes'][$l['vat_code']] ?? $setup['tax_codes']['standard']), 'Description' => $l['description'] !== '' ? mb_substr($l['description'], 0, 500) : 'Item',
            'Quantity' => 1, 'UnitPriceExclusive' => round(abs($l['net_minor']) / 100, 2), 'Exclusive' => round(abs($l['net_minor']) / 100, 2), 'Tax' => round(abs($l['vat_minor']) / 100, 2),
            'Total' => round((abs($l['net_minor']) + abs($l['vat_minor'])) / 100, 2),
        ], $doc['lines']);
        $response = $this->send(fn () => $this->api($session)->post(self::API.$service.'/Save?'.http_build_query($this->query($session, ['useSystemDocumentNumber' => 'false'])), array_filter([
            'CustomerId' => is_numeric($doc['contact_id']) ? (int) $doc['contact_id'] : $doc['contact_id'], 'Date' => $doc['date'], 'DueDate' => $doc['due'],
            'DocumentNumber' => mb_substr($doc['number'], 0, 100), 'Reference' => $doc['reference'], 'Inclusive' => false, 'Lines' => $lines,
        ], static fn ($v): bool => $v !== null)));

        return $this->idFrom($response);
    }

    /**
     * @param  array<string, string>  $extra
     * @return array<string, string>
     */
    private function query(SyncSession $session, array $extra = [], bool $company = true): array
    {
        return ['apikey' => $session->keys['client_id'], ...($company ? ['companyid' => $session->tenantId] : []), ...$extra];
    }

    /** @return list<array<string, mixed>> */
    private function results(Response $response): array
    {
        $data = $response->json('Results') ?? $response->json();

        return array_values(array_filter(is_array($data) ? $data : [], 'is_array'));
    }

    private static function quote(string $value): string
    {
        return str_replace("'", "''", $value);
    }

    private function api(SyncSession $session, bool $json = true): PendingRequest
    {
        /** @var array{u?: string, p?: string} $login */
        $login = json_decode($session->accessToken, true, 4) ?: [];
        $request = Http::timeout(20)->connectTimeout(5)->withBasicAuth((string) ($login['u'] ?? ''), (string) ($login['p'] ?? ''))->acceptJson();

        return $json ? $request->asJson() : $request;
    }

    /** @param  callable(): Response  $call */
    private function send(callable $call): Response
    {
        try {
            $response = $call();
        } catch (ConnectionException) {
            throw new ProblemException(503, 'sync-unreachable', 'Sage can’t be reached', 'We couldn’t reach Sage. We’ll try again shortly.');
        }
        if (in_array($response->status(), [401, 403], true)) {
            throw new ProblemException(401, 'sync-reconnect', 'Sign in to Sage again', 'Sage didn’t accept the user’s email address and password. Choose “Reconnect” and enter them again.');
        }
        if ($response->status() === 429) {
            throw new ProblemException(429, 'sync-busy', 'Sage asked us to slow down', 'Sage limits how often it can be asked. We’ll carry on in a few minutes.');
        }
        if ($response->status() === 400 || $response->status() === 422) {
            $message = $response->json('Message') ?? $response->json('ExceptionMessage') ?? $response->body();
            throw new SyncRefused(mb_substr(is_string($message) ? strip_tags($message) : 'Sage refused it.', 0, 300));
        }
        if (! $response->successful()) {
            throw new ProblemException(502, 'sync-error', 'Sage answered with an error', 'Sage answered with an error ('.$response->status().'). We’ll try again shortly.');
        }

        return $response;
    }

    private function idFrom(Response $response): string
    {
        $id = $response->json('ID');
        if (! is_int($id) && ! is_string($id)) {
            throw new ProblemException(502, 'sync-error', 'Sage answered with an error', 'Sage didn’t say what it saved. We’ll check again on the next sync.');
        }

        return (string) $id;
    }
}
