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
 * QuickBooks Online's Accounting API (Sprint 36B). The company is the
 * "realm" QuickBooks names on the way back from sign-in. Creates carry a
 * requestid, so a retry never makes a second invoice or payment; changes
 * are found with a query on MetaData.LastUpdatedTime.
 *
 * @phpstan-import-type Keys from AccountingProvider
 * @phpstan-import-type Tokens from AccountingProvider
 * @phpstan-import-type Line from AccountingProvider
 * @phpstan-import-type Outgoing from AccountingProvider
 * @phpstan-import-type Setup from AccountingProvider
 * @phpstan-import-type RemoteInvoice from AccountingProvider
 */
final class QuickBooksProvider implements AccountingProvider
{
    public const AUTHORIZE_URL = 'https://appcenter.intuit.com/connect/oauth2';

    public const TOKEN_URL = 'https://oauth.platform.intuit.com/oauth2/v1/tokens/bearer';

    public const API = 'https://quickbooks.api.intuit.com/v3/company/';

    private const MINOR_VERSION = '75';

    private const PAGE = 100;

    public function key(): string
    {
        return 'quickbooks';
    }

    public function name(): string
    {
        return 'QuickBooks';
    }

    public function usesSignInPage(): bool
    {
        return true;
    }

    public function login(array $keys, string $username, string $password): string
    {
        throw new ProblemException(409, 'sync-sign-in-page', 'Sign in on QuickBooks’ page', 'QuickBooks is connected by signing in on Intuit’s own page.');
    }

    public function authorizeUrl(array $keys, string $redirectUri, string $state, string $codeChallenge): string
    {
        return self::AUTHORIZE_URL.'?'.http_build_query([
            'client_id' => $keys['client_id'], 'response_type' => 'code', 'scope' => 'com.intuit.quickbooks.accounting', 'redirect_uri' => $redirectUri, 'state' => $state,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public function exchange(array $keys, string $code, string $redirectUri, string $verifier): array
    {
        return $this->token($keys, ['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $redirectUri]);
    }

    public function refresh(array $keys, string $refreshToken): array
    {
        return $this->token($keys, ['grant_type' => 'refresh_token', 'refresh_token' => $refreshToken]);
    }

    public function organisations(SyncSession $session): array
    {
        if ($session->tenantId === '') {
            throw new ProblemException(422, 'sync-no-organisation', 'No company was chosen', 'Sign in again and choose the QuickBooks company.');
        }
        $info = $this->send(fn () => $this->api($session)->get($this->url($session, 'companyinfo/'.$session->tenantId)));

        return [['id' => $session->tenantId, 'name' => (string) ($info->json('CompanyInfo.CompanyName') ?? 'QuickBooks company')]];
    }

    public function taxCodes(SyncSession $session): array
    {
        $codes = $this->query($session, 'select * from TaxCode where Active = true', 'TaxCode');
        $find = static function (array $words) use ($codes): ?string {
            foreach ($codes as $c) {
                $name = mb_strtolower((string) ($c['Name'] ?? ''));
                foreach ($words as $w) {
                    if (str_contains($name, $w) && isset($c['Id'])) {
                        return (string) $c['Id'];
                    }
                }
            }

            return null;
        };
        $standard = $find(['standard', '15']) ?? (isset($codes[0]['Id']) ? (string) $codes[0]['Id'] : 'TAX');

        return ['standard' => $standard, 'zero' => $find(['zero']) ?? $standard, 'exempt' => $find(['exempt']) ?? $find(['zero']) ?? $standard];
    }

    public function accounts(SyncSession $session): array
    {
        $items = $this->query($session, "select * from Item where Type = 'Service' and Active = true", 'Item');
        $banks = $this->query($session, "select * from Account where AccountType = 'Bank' and Active = true", 'Account');

        return [
            'sales' => array_values(array_map(static fn (array $i): array => ['code' => (string) $i['Id'], 'name' => (string) ($i['Name'] ?? 'Item')], array_filter($items, static fn (array $i): bool => isset($i['Id'])))),
            'bank' => array_values(array_map(static fn (array $a): array => ['id' => (string) $a['Id'], 'name' => (string) ($a['Name'] ?? 'Bank')], array_filter($banks, static fn (array $a): bool => isset($a['Id'])))),
        ];
    }

    public function contact(SyncSession $session, string $name, ?string $email): string
    {
        $name = mb_substr(trim($name) !== '' ? trim($name) : 'Customer', 0, 100);
        $found = $this->query($session, "select * from Customer where DisplayName = '".self::quote($name)."'", 'Customer');
        if (isset($found[0]['Id'])) {
            return (string) $found[0]['Id'];
        }
        $made = $this->send(fn () => $this->api($session)->post($this->url($session, 'customer'), array_filter(['DisplayName' => $name, 'PrimaryEmailAddr' => $email !== null ? ['Address' => $email] : null])));

        return $this->idFrom($made, 'Customer.Id');
    }

    public function findInvoice(SyncSession $session, string $number, int $totalMinor): ?string
    {
        foreach ($this->query($session, "select * from Invoice where DocNumber = '".self::quote($number)."'", 'Invoice') as $i) {
            if (XeroProvider::minor($i['TotalAmt'] ?? 0) === $totalMinor && isset($i['Id'])) {
                return (string) $i['Id'];
            }
        }

        return null;
    }

    public function createInvoice(SyncSession $session, array $invoice, array $setup, string $idempotencyKey): string
    {
        $response = $this->send(fn () => $this->api($session)->post($this->url($session, 'invoice', $idempotencyKey), array_filter([
            'CustomerRef' => ['value' => $invoice['contact_id']], 'DocNumber' => mb_substr($invoice['number'], 0, 21), 'TxnDate' => $invoice['date'], 'DueDate' => $invoice['due_date'],
            'GlobalTaxCalculation' => 'TaxExcluded', 'Line' => $this->lines($invoice['lines'], $setup), 'PrivateNote' => $invoice['reference'],
        ], static fn ($v): bool => $v !== null)));

        return $this->idFrom($response, 'Invoice.Id');
    }

    public function createCreditNote(SyncSession $session, array $creditNote, array $setup, string $idempotencyKey): string
    {
        $response = $this->send(fn () => $this->api($session)->post($this->url($session, 'creditmemo', $idempotencyKey), [
            'CustomerRef' => ['value' => $creditNote['contact_id']], 'DocNumber' => mb_substr($creditNote['number'], 0, 21), 'TxnDate' => $creditNote['date'],
            'GlobalTaxCalculation' => 'TaxExcluded', 'Line' => $this->lines($creditNote['lines'], $setup),
        ]));

        return $this->idFrom($response, 'CreditMemo.Id');
    }

    public function createPayment(SyncSession $session, string $invoiceId, string $bankAccount, int $amountMinor, string $date, ?string $reference, string $idempotencyKey): string
    {
        $invoice = $this->send(fn () => $this->api($session)->get($this->url($session, 'invoice/'.$invoiceId)));
        $customer = $invoice->json('Invoice.CustomerRef.value');
        if (! is_string($customer)) {
            throw new SyncRefused('The invoice isn’t in QuickBooks any more.');
        }
        $amount = round($amountMinor / 100, 2);
        $response = $this->send(fn () => $this->api($session)->post($this->url($session, 'payment', $idempotencyKey), array_filter([
            'CustomerRef' => ['value' => $customer], 'TotalAmt' => $amount, 'TxnDate' => $date, 'DepositToAccountRef' => ['value' => $bankAccount],
            'PaymentRefNum' => $reference !== null ? mb_substr($reference, 0, 21) : null,
            'Line' => [['Amount' => $amount, 'LinkedTxn' => [['TxnId' => $invoiceId, 'TxnType' => 'Invoice']]]],
        ], static fn ($v): bool => $v !== null)));

        // The same id payments() reports for this payment on this invoice.
        return $this->idFrom($response, 'Payment.Id').':'.$invoiceId;
    }

    public function invoices(SyncSession $session, ?\DateTimeInterface $since, int $page): array
    {
        $where = $since !== null ? " where MetaData.LastUpdatedTime > '".CarbonImmutable::instance($since)->utc()->format('Y-m-d\TH:i:s\Z')."'" : '';
        $rows = $this->query($session, 'select * from Invoice'.$where.' orderby MetaData.LastUpdatedTime startposition '.(($page - 1) * self::PAGE + 1).' maxresults '.self::PAGE, 'Invoice');
        $out = [];
        foreach ($rows as $i) {
            if (isset($i['Id'])) {
                $out[] = $this->invoiceFrom($i);
            }
        }

        return $out;
    }

    public function payments(SyncSession $session, ?\DateTimeInterface $since, int $page): array
    {
        $where = $since !== null ? " where MetaData.LastUpdatedTime > '".CarbonImmutable::instance($since)->utc()->format('Y-m-d\TH:i:s\Z')."'" : '';
        $rows = $this->query($session, 'select * from Payment'.$where.' orderby MetaData.LastUpdatedTime startposition '.(($page - 1) * self::PAGE + 1).' maxresults '.self::PAGE, 'Payment');
        $out = [];
        foreach ($rows as $p) {
            // One QuickBooks payment can settle several invoices: one entry for each.
            foreach ((array) ($p['Line'] ?? []) as $l) {
                foreach ((array) (is_array($l) ? ($l['LinkedTxn'] ?? []) : []) as $t) {
                    if (is_array($t) && ($t['TxnType'] ?? '') === 'Invoice' && isset($p['Id'], $t['TxnId'])) {
                        $out[] = ['id' => $p['Id'].':'.$t['TxnId'], 'invoice_id' => (string) $t['TxnId'], 'amount_minor' => XeroProvider::minor($l['Amount'] ?? 0),
                            'date' => XeroProvider::date($p['TxnDate'] ?? null) ?? SaDate::todayImmutable()->toDateString(),
                            'reference' => is_string($p['PaymentRefNum'] ?? null) ? $p['PaymentRefNum'] : null, 'deleted' => false];
                    }
                }
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $i
     * @return RemoteInvoice
     */
    private function invoiceFrom(array $i): array
    {
        $lines = [];
        foreach ((array) ($i['Line'] ?? []) as $l) {
            if (is_array($l) && ($l['DetailType'] ?? '') === 'SalesItemLineDetail') {
                $lines[] = ['description' => mb_substr((string) ($l['Description'] ?? ''), 0, 500), 'net_minor' => XeroProvider::minor($l['Amount'] ?? 0), 'vat_minor' => 0, 'vat_code' => 'exempt'];
            }
        }
        // QuickBooks gives the VAT for the whole invoice: share it over the lines by amount, the last line taking what's left.
        $tax = XeroProvider::minor($i['TxnTaxDetail']['TotalTax'] ?? 0);
        $net = array_sum(array_column($lines, 'net_minor'));
        $left = $tax;
        foreach ($lines as $n => $line) {
            $share = $n === array_key_last($lines) ? $left : ($net !== 0 ? intdiv($tax * $line['net_minor'], $net) : 0);
            $left -= $share;
            $lines[$n]['vat_minor'] = $share;
            $lines[$n]['vat_code'] = $share !== 0 ? 'standard' : 'zero';
        }
        $total = XeroProvider::minor($i['TotalAmt'] ?? 0);
        $voided = $total === 0 && str_contains(mb_strtolower((string) ($i['PrivateNote'] ?? '')), 'voided');

        return [
            'id' => (string) $i['Id'], 'number' => (string) ($i['DocNumber'] ?? ''), 'status' => $voided ? 'void' : (XeroProvider::minor($i['Balance'] ?? 0) === 0 ? 'paid' : 'open'),
            'date' => XeroProvider::date($i['TxnDate'] ?? null) ?? SaDate::todayImmutable()->toDateString(), 'due_date' => XeroProvider::date($i['DueDate'] ?? null),
            'contact_name' => (string) ($i['CustomerRef']['name'] ?? 'Customer'),
            'contact_email' => is_string($i['BillEmail']['Address'] ?? null) ? $i['BillEmail']['Address'] : null,
            'reference' => null, 'total_minor' => $total, 'lines' => $lines,
        ];
    }

    public function customers(SyncSession $session, int $page): array
    {
        $rows = $this->query($session, 'select * from Customer where Active = true startposition '.(($page - 1) * self::PAGE + 1).' maxresults '.self::PAGE, 'Customer');

        return array_values(array_map(static fn (array $c): array => ['name' => trim((string) ($c['DisplayName'] ?? '')),
            'email' => is_string($c['PrimaryEmailAddr']['Address'] ?? null) ? $c['PrimaryEmailAddr']['Address'] : null],
            array_filter($rows, static fn (array $c): bool => trim((string) ($c['DisplayName'] ?? '')) !== '')));
    }

    public function openInvoices(SyncSession $session, string $before, int $page): array
    {
        $rows = $this->query($session, "select * from Invoice where Balance > '0' and TxnDate < '".$before."' startposition ".(($page - 1) * self::PAGE + 1).' maxresults '.self::PAGE, 'Invoice');
        $out = [];
        foreach ($rows as $i) {
            if (isset($i['Id']) && XeroProvider::minor($i['Balance'] ?? 0) > 0) {
                $out[] = [...$this->invoiceFrom($i), 'due_minor' => XeroProvider::minor($i['Balance'])];
            }
        }

        return $out;
    }

    public function invoicesBetween(SyncSession $session, string $from, string $to, int $page): array
    {
        $rows = $this->query($session, "select * from Invoice where TxnDate >= '".$from."' and TxnDate <= '".$to."' startposition ".(($page - 1) * self::PAGE + 1).' maxresults '.self::PAGE, 'Invoice');
        $out = [];
        foreach ($rows as $i) {
            $total = XeroProvider::minor($i['TotalAmt'] ?? 0);
            if (isset($i['Id']) && $total !== 0) {
                $out[] = ['id' => (string) $i['Id'], 'number' => (string) ($i['DocNumber'] ?? ''), 'date' => XeroProvider::date($i['TxnDate'] ?? null) ?? $from, 'total_minor' => $total];
            }
        }

        return $out;
    }

    /**
     * QuickBooks' trial balance report: each account's debit or credit (QuickBooks has no account codes unless numbers are switched on).
     *
     * @return list<array{code: string, name: string, amount_minor: int}>
     */
    public function trialBalance(SyncSession $session, string $asAt): array
    {
        $response = $this->send(fn () => $this->api($session)->get(self::API.rawurlencode($session->tenantId).'/reports/TrialBalance', ['end_date' => $asAt, 'minorversion' => self::MINOR_VERSION]));
        $out = [];
        foreach ((array) ($response->json('Rows.Row') ?? []) as $row) {
            $cols = is_array($row) ? ($row['ColData'] ?? null) : null;
            if (! is_array($cols) || count($cols) < 3 || ($row['type'] ?? 'Data') === 'Section') {
                continue;
            }
            $label = trim((string) ($cols[0]['value'] ?? ''));
            $amount = XeroProvider::minor($cols[1]['value'] ?? 0) - XeroProvider::minor($cols[2]['value'] ?? 0);
            if ($label === '' || $amount === 0) {
                continue;
            }
            $code = preg_match('/^(\d{3,})\s+(.*)$/', $label, $m) === 1 ? $m[1] : '';
            $out[] = ['code' => $code, 'name' => $code !== '' ? trim($m[2]) : $label, 'amount_minor' => $amount];
        }

        return $out;
    }

    /**
     * @param  list<Line>  $lines
     * @param  Setup  $setup
     * @return list<array<string, mixed>>
     */
    private function lines(array $lines, array $setup): array
    {
        return array_map(static fn (array $l): array => ['DetailType' => 'SalesItemLineDetail', 'Amount' => round(abs($l['net_minor']) / 100, 2),
            'Description' => $l['description'] !== '' ? mb_substr($l['description'], 0, 4000) : 'Item',
            'SalesItemLineDetail' => ['ItemRef' => ['value' => $setup['sales_account']], 'Qty' => 1, 'UnitPrice' => round(abs($l['net_minor']) / 100, 2),
                'TaxCodeRef' => ['value' => $setup['tax_codes'][$l['vat_code']] ?? $setup['tax_codes']['standard']]]], $lines);
    }

    /** @return list<array<string, mixed>> */
    private function query(SyncSession $session, string $query, string $entity): array
    {
        $response = $this->send(fn () => $this->api($session)->get($this->url($session, 'query'), ['query' => $query]));

        return array_values(array_filter((array) ($response->json('QueryResponse.'.$entity) ?? []), 'is_array'));
    }

    private static function quote(string $value): string
    {
        return str_replace(['\\', "'"], ['\\\\', "\\'"], $value);
    }

    private function url(SyncSession $session, string $path, ?string $requestId = null): string
    {
        return self::API.rawurlencode($session->tenantId).'/'.$path.'?'.http_build_query(array_filter(['minorversion' => self::MINOR_VERSION, 'requestid' => $requestId]));
    }

    private function api(SyncSession $session): PendingRequest
    {
        return Http::timeout(20)->connectTimeout(5)->withToken($session->accessToken)->acceptJson();
    }

    /** @param  callable(): Response  $call */
    private function send(callable $call): Response
    {
        try {
            $response = $call();
        } catch (ConnectionException) {
            throw new ProblemException(503, 'sync-unreachable', 'QuickBooks can’t be reached', 'We couldn’t reach QuickBooks. We’ll try again shortly.');
        }
        if (in_array($response->status(), [401, 403], true)) {
            throw new ProblemException(401, 'sync-reconnect', 'Sign in to QuickBooks again', 'QuickBooks asked you to sign in again. Choose “Reconnect”.');
        }
        if ($response->status() === 429) {
            throw new ProblemException(429, 'sync-busy', 'QuickBooks asked us to slow down', 'QuickBooks limits how often it can be asked. We’ll carry on in a few minutes.');
        }
        if ($response->status() === 400) {
            $messages = [];
            foreach ((array) ($response->json('Fault.Error') ?? []) as $e) {
                if (is_array($e)) {
                    $messages[] = trim((string) ($e['Message'] ?? '').(isset($e['Detail']) ? ': '.$e['Detail'] : ''));
                }
            }
            throw new SyncRefused($messages !== [] ? implode(' ', array_unique($messages)) : 'QuickBooks refused it.');
        }
        if (! $response->successful()) {
            throw new ProblemException(502, 'sync-error', 'QuickBooks answered with an error', 'QuickBooks answered with an error ('.$response->status().'). We’ll try again shortly.');
        }

        return $response;
    }

    private function idFrom(Response $response, string $path): string
    {
        $id = $response->json($path);
        if (! is_string($id) && ! is_int($id)) {
            throw new ProblemException(502, 'sync-error', 'QuickBooks answered with an error', 'QuickBooks didn’t say what it saved. We’ll check again on the next sync.');
        }

        return (string) $id;
    }

    /**
     * @param  Keys  $keys
     * @param  array<string, string>  $grant
     * @return Tokens
     */
    private function token(array $keys, array $grant): array
    {
        try {
            $response = Http::timeout(20)->asForm()->acceptJson()->withBasicAuth($keys['client_id'], $keys['client_secret'])->post(self::TOKEN_URL, $grant);
        } catch (ConnectionException) {
            throw new ProblemException(503, 'sync-unreachable', 'QuickBooks can’t be reached', 'We couldn’t reach QuickBooks. Try again shortly.');
        }
        if (in_array($response->status(), [400, 401], true)) {
            throw new ProblemException(401, 'sync-reconnect', 'Sign in to QuickBooks again', 'QuickBooks asked you to sign in again. Choose “Reconnect”.');
        }
        $access = $response->json('access_token');
        $refresh = $response->json('refresh_token');
        if (! $response->successful() || ! is_string($access) || ! is_string($refresh)) {
            throw new ProblemException(502, 'sync-error', 'QuickBooks answered with an error', 'QuickBooks answered with an error ('.$response->status().'). Try again shortly.');
        }

        return ['access_token' => $access, 'refresh_token' => $refresh];
    }
}
