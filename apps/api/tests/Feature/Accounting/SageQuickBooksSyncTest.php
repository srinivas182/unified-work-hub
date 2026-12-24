<?php

declare(strict_types=1);

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * Sprint 36B (ADR-0100): the same sync with Sage Business Cloud Accounting
 * (South Africa, API v2.0.0) and QuickBooks Online, each against a small fake.
 */
final class SyncFakes
{
    /** A made-up Sage API key, put together at run time so scanners don't mistake it for a real one. */
    public static function sageKey(): string
    {
        return implode('-', ['0000aaaa', '1111', '2222', '3333', str_repeat('4', 12)]);
    }

    /** @var array<string, mixed> */
    public static array $s = [];
}

beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    $this->travelTo('2026-12-24 10:00:00');
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    actAs($this->ws, $this->ws->owner);
    api('POST', 'accounting/books', ['company_id' => $this->ekasi, 'industry' => 'services', 'year_end_month' => 2, 'starts_on' => '2026-03-01'])->assertCreated();
    api('PUT', 'billing/settings', ['company_id' => $this->ekasi, 'vat_registered' => true, 'vat_number' => '4123456789', 'invoice_prefix' => 'EKA-', 'credit_prefix' => 'EKA-CN',
        'invoice_due_days' => 30, 'bank_details' => 'FNB'])->assertOk();
    $this->client = api('POST', 'clients', ['name' => 'Orlando Clinic', 'home_company_id' => $this->ekasi])->assertCreated()->json('data');
    SyncFakes::$s = ['customers' => [], 'invoices' => [], 'receipts' => [], 'payments' => [], 'seq' => 100, 'requests' => []];
    Http::fake(fn (Request $r) => str_contains($r->url(), 'sageone.co.za') ? fakeSage($r) : fakeQuickBooks($r));
});

function fakeSage(Request $r)
{
    $x = &SyncFakes::$s;
    $path = (string) parse_url($r->url(), PHP_URL_PATH);
    parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);
    $x['requests'][] = $r->method().' '.$path;
    if (($q['apikey'] ?? '') !== SyncFakes::sageKey() || $r->header('Authorization') !== ['Basic '.base64_encode('sync@ekasi.co.za:right-'.'pass')]) {
        return Http::response(['Message' => 'Authorization has been denied for this request.'], 401);
    }
    $service = str_replace('/api/2.0.0/', '', $path);
    $filter = (string) ($q['$filter'] ?? '');
    $list = fn (array $rows) => Http::response(['TotalResults' => count($rows), 'ReturnedResults' => count($rows), 'Results' => array_values($rows)]);
    if ($service === 'Company/Get') {
        return $list([['ID' => 4417, 'Name' => 'Ekasi iT Solutions (Pty) Ltd']]);
    }
    if (($q['companyid'] ?? '') !== '4417') {
        return Http::response(['Message' => 'Company not found'], 400);
    }
    preg_match("/eq '(.*)'/", $filter, $m);

    return match (true) {
        $service === 'TaxType/Get' => $list([['ID' => 11, 'Name' => 'Standard Rate', 'Percentage' => 15.0], ['ID' => 12, 'Name' => 'Zero Rated', 'Percentage' => 0.0], ['ID' => 13, 'Name' => 'Exempt', 'Percentage' => 0.0]]),
        $service === 'Account/Get' => $list([['ID' => 501, 'Name' => 'Sales', 'Category' => ['Description' => 'Sales'], 'Active' => true], ['ID' => 900, 'Name' => 'Rent', 'Category' => ['Description' => 'Expenses']]]),
        $service === 'BankAccount/Get' => $list([['ID' => 77, 'Name' => 'FNB Business']]),
        $service === 'Customer/Get' => $list(array_filter($x['customers'], fn ($c) => $c['Name'] === ($m[1] ?? null))),
        $service === 'Customer/Save' => (function () use (&$x, $r) {
            $c = ['ID' => ++$x['seq']] + $r->data();
            $x['customers'][] = $c;

            return Http::response($c);
        })(),
        $service === 'TaxInvoice/Get' => $list(array_filter($x['invoices'], fn ($i) => $filter === '' || str_starts_with($filter, 'Modified') || $i['DocumentNumber'] === ($m[1] ?? null))),
        str_starts_with($service, 'TaxInvoice/Get/') => Http::response(collect($x['invoices'])->firstWhere('ID', (int) basename($service))),
        $service === 'TaxInvoice/Save', $service === 'CustomerReturn/Save' => (function () use (&$x, $r, $q) {
            $d = $r->data();
            $doc = ['ID' => ++$x['seq'], 'Total' => array_sum(array_column($d['Lines'], 'Total')), 'AmountDue' => array_sum(array_column($d['Lines'], 'Total')), '_sent' => $d, '_system' => $q['useSystemDocumentNumber']] + $d;
            $x['invoices'][] = $doc;

            return Http::response($doc);
        })(),
        $service === 'CustomerReceipt/Get' => $list($x['receipts']),
        $service === 'CustomerReceipt/Save' => (function () use (&$x, $r) {
            $p = ['ID' => ++$x['seq']] + $r->data();
            $x['receipts'][] = $p;

            return Http::response($p);
        })(),
        default => Http::response(['Message' => 'not faked '.$service], 404),
    };
}

function fakeQuickBooks(Request $r)
{
    $x = &SyncFakes::$s;
    $url = $r->url();
    if (str_contains($url, 'oauth.platform.intuit.com')) {
        return Http::response(['access_token' => 'qb-access', 'refresh_token' => 'qb-refresh-'.(++$x['seq']), 'token_type' => 'bearer']);
    }
    $path = (string) parse_url($url, PHP_URL_PATH);
    parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
    $x['requests'][] = $r->method().' '.$path.' '.($q['requestid'] ?? '');
    if (! str_starts_with($path, '/v3/company/9130357/')) {
        return Http::response(['Fault' => ['Error' => [['Message' => 'wrong realm']]]], 403);
    }
    $what = substr($path, strlen('/v3/company/9130357/'));
    if ($what === 'query') {
        $query = (string) $q['query'];
        preg_match("/= '(.*)'/", $query, $m);
        $entity = preg_match('/from (\w+)/', $query, $e) === 1 ? $e[1] : '';
        $rows = match ($entity) {
            'TaxCode' => [['Id' => '3', 'Name' => 'Standard Rate 15%'], ['Id' => '5', 'Name' => 'Zero Rated'], ['Id' => '6', 'Name' => 'Exempt']],
            'Item' => [['Id' => '1', 'Name' => 'Services']],
            'Account' => [['Id' => '35', 'Name' => 'FNB Business']],
            'Customer' => array_values(array_filter($x['customers'], fn ($c) => $c['DisplayName'] === ($m[1] ?? null))),
            'Invoice' => array_values(array_filter($x['invoices'], fn ($i) => ! str_contains($query, 'DocNumber') || $i['DocNumber'] === ($m[1] ?? null))),
            'Payment' => $x['payments'],
            default => [],
        };

        return Http::response(['QueryResponse' => [$entity => $rows]]);
    }
    if ($what === 'companyinfo/9130357') {
        return Http::response(['CompanyInfo' => ['CompanyName' => 'Ekasi iT Solutions (Pty) Ltd']]);
    }
    if ($what === 'customer') {
        $c = ['Id' => (string) ++$x['seq']] + $r->data();
        $x['customers'][] = $c;

        return Http::response(['Customer' => $c]);
    }
    if (str_starts_with($what, 'invoice/')) {
        return Http::response(['Invoice' => collect($x['invoices'])->firstWhere('Id', basename($what))]);
    }
    if (in_array($what, ['invoice', 'creditmemo', 'payment'], true)) {
        foreach ($x[$what === 'payment' ? 'payments' : 'invoices'] as $existing) {
            if (($existing['_requestid'] ?? null) === $q['requestid']) {
                return Http::response([$what === 'payment' ? 'Payment' : 'Invoice' => $existing]);
            }
        }
        $d = $r->data();
        if ($what === 'payment') {
            $p = ['Id' => (string) ++$x['seq'], '_requestid' => $q['requestid']] + $d;
            $x['payments'][] = $p;

            return Http::response(['Payment' => $p]);
        }
        $net = array_sum(array_column($d['Line'], 'Amount'));
        $doc = ['Id' => (string) ++$x['seq'], '_requestid' => $q['requestid'], '_kind' => $what, 'TotalAmt' => round($net * 1.15, 2), 'Balance' => round($net * 1.15, 2)] + $d;
        $x['invoices'][] = $doc;

        return Http::response([$what === 'invoice' ? 'Invoice' : 'CreditMemo' => $doc]);
    }

    return Http::response(['Fault' => ['Error' => [['Message' => 'not faked '.$what]]]], 404);
}

function issueFor36b(object $t, int $rand, string $on): array
{
    $t->travelTo($on.' 09:00:00');
    $i = api('POST', 'billing/invoices', ['company_id' => $t->ekasi, 'client_id' => $t->client['id']])->assertCreated()->json('data');
    api('PUT', "billing/invoices/{$i['id']}", ['bill_to' => ['name' => 'Orlando Clinic', 'address' => '1 Mahalefele Road'],
        'lines' => [['kind' => 'item', 'description' => 'Access points', 'quantity_milli' => 1000, 'unit_price_minor' => $rand * 100]]])->assertOk();

    return api('POST', "billing/invoices/{$i['id']}/issue")->assertOk()->json('data');
}

it('connects Sage with a Sage user, finds its VAT codes, and syncs both ways without copying twice', function (): void {
    api('PUT', 'integrations/sage', ['company_id' => $this->ekasi, 'values' => ['api_key' => SyncFakes::sageKey()]])->assertOk()->assertJsonPath('data.status', 'connected');
    api('POST', 'accounting/sync/connect', ['company_id' => $this->ekasi, 'provider' => 'sage', 'redirect_uri' => $this->origin.'/accounting/sync-return'])->assertStatus(409);
    api('POST', 'accounting/sync/login', ['company_id' => $this->ekasi, 'provider' => 'sage', 'username' => 'sync@ekasi.co.za', 'password' => 'wrong'])->assertStatus(401)
        ->assertJsonPath('title', 'Sign in to Sage again');
    api('POST', 'accounting/sync/login', ['company_id' => $this->ekasi, 'provider' => 'sage', 'username' => 'sync@ekasi.co.za', 'password' => 'right-'.'pass'])->assertOk()
        ->assertJsonPath('data.status', 'setup');
    expect($this->ws->within(fn () => DB::table('acc_sync_connections')->value('refresh_token')))->not->toContain('right-');
    $accounts = api('GET', 'accounting/sync/accounts?company_id='.$this->ekasi)->assertOk()->json('data');
    expect($accounts)->toBe(['sales' => [['code' => '501', 'name' => 'Sales']], 'bank' => [['id' => '77', 'name' => 'FNB Business']]]);
    api('PUT', 'accounting/sync/settings', ['company_id' => $this->ekasi, 'start_on' => '2026-12-01', 'send' => true, 'bring' => true, 'sales_account' => '501', 'bank_account' => '77', 'bank_account_name' => 'FNB Business'])->assertOk();
    expect(json_decode((string) $this->ws->within(fn () => DB::table('acc_sync_connections')->value('tax_codes')), true))->toBe(['standard' => '11', 'zero' => '12', 'exempt' => '13']);

    $here = issueFor36b($this, 1000, '2026-12-05');
    api('POST', "billing/invoices/{$here['id']}/payments", ['amount_minor' => 115000, 'method' => 'eft', 'received_on' => '2026-12-05'])->assertCreated();
    SyncFakes::$s['invoices'][] = ['ID' => 9001, 'DocumentNumber' => 'SI-0042', 'Date' => '2026-12-10T00:00:00', 'DueDate' => '2027-01-09T00:00:00', 'CustomerName' => 'Sizwe Builders',
        'Customer' => ['Email' => 'accounts@sizwe.co.za'], 'Inclusive' => false, 'Total' => 2300.0, 'AmountDue' => 0.0, 'Lines' => [['Description' => 'Network audit', 'Exclusive' => 2000.0, 'Tax' => 300.0, 'Total' => 2300.0]]];
    SyncFakes::$s['receipts'][] = ['ID' => 9100, 'Date' => '2026-12-12T00:00:00', 'Total' => 2300.0, 'Reference' => 'SI-0042'];
    $this->travelTo('2026-12-24 10:00:00');

    $r = api('POST', 'accounting/sync/run', ['company_id' => $this->ekasi])->assertOk()->json('data.result');
    expect($r)->toBe(['sent_invoices' => 1, 'sent_payments' => 1, 'brought_invoices' => 1, 'brought_payments' => 1, 'matched' => 0, 'issues' => 0]);
    $sent = collect(SyncFakes::$s['invoices'])->firstWhere('DocumentNumber', $here['number']);
    expect($sent['_system'])->toBe('false')->and($sent['_sent']['Lines'][0])->toMatchArray(['SelectionId' => 501, 'LineType' => 1, 'TaxTypeId' => 11, 'UnitPriceExclusive' => 1000.0, 'Tax' => 150.0])
        ->and(SyncFakes::$s['receipts'][1])->toMatchArray(['BankAccountId' => 77, 'Total' => 1150.0, 'Reference' => $here['number']])
        ->and(collect(SyncFakes::$s['customers'])->pluck('Name')->all())->toBe(['Orlando Clinic']);
    $brought = $this->ws->within(fn () => Invoice::query()->where('number', 'SI-0042')->first());
    expect($brought?->total_minor)->toBe(230000)->and((int) $this->ws->within(fn () => Payment::query()->where('invoice_id', $brought?->id)->sum('amount_minor')))->toBe(230000);

    // Again: Sage has no idempotency key, so a second run must still change nothing.
    $again = api('POST', 'accounting/sync/run', ['company_id' => $this->ekasi])->assertOk()->json('data.result');
    expect(array_sum($again))->toBe(0)->and(count(SyncFakes::$s['invoices']))->toBe(2)->and(count(SyncFakes::$s['receipts']))->toBe(2);
});

it('connects QuickBooks through Intuit’s sign-in with the company id, and syncs both ways', function (): void {
    api('PUT', 'integrations/quickbooks', ['company_id' => $this->ekasi, 'values' => ['client_id' => 'AB'.str_repeat('x1', 20), 'client_secret' => 'q'.'secret']])->assertOk();
    $url = api('POST', 'accounting/sync/connect', ['company_id' => $this->ekasi, 'provider' => 'quickbooks', 'redirect_uri' => $this->origin.'/accounting/sync-return'])->assertOk()->json('data.url');
    expect($url)->toStartWith('https://appcenter.intuit.com/connect/oauth2?')->toContain('scope=com.intuit.quickbooks.accounting');
    parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
    api('POST', 'accounting/sync/complete', ['code' => 'c', 'state' => $q['state'], 'realm_id' => '9130357'])->assertOk()->assertJsonPath('data.status', 'setup');
    expect(api('GET', 'accounting/sync?company_id='.$this->ekasi)->json('data.connection.organisation'))->toBe('Ekasi iT Solutions (Pty) Ltd');
    api('PUT', 'accounting/sync/settings', ['company_id' => $this->ekasi, 'start_on' => '2026-12-01', 'send' => true, 'bring' => true, 'sales_account' => '1', 'bank_account' => '35', 'bank_account_name' => 'FNB Business'])->assertOk();

    $here = issueFor36b($this, 1000, '2026-12-05');
    api('POST', "billing/invoices/{$here['id']}/payments", ['amount_minor' => 50000, 'method' => 'eft', 'received_on' => '2026-12-05'])->assertCreated();
    // A QuickBooks invoice with two lines, VAT given for the whole invoice, paid by one payment.
    SyncFakes::$s['invoices'][] = ['Id' => '501', 'DocNumber' => '1042', 'TxnDate' => '2026-12-10', 'DueDate' => '2027-01-09', 'CustomerRef' => ['value' => '9', 'name' => 'Sizwe Builders'],
        'TotalAmt' => 3450.0, 'Balance' => 0.0, 'TxnTaxDetail' => ['TotalTax' => 450.0],
        'Line' => [['DetailType' => 'SalesItemLineDetail', 'Amount' => 2000.0, 'Description' => 'Audit'], ['DetailType' => 'SalesItemLineDetail', 'Amount' => 1000.0, 'Description' => 'Report'], ['DetailType' => 'SubTotalLineDetail', 'Amount' => 3000.0]]];
    SyncFakes::$s['payments'][] = ['Id' => '601', 'TxnDate' => '2026-12-12', 'TotalAmt' => 3450.0, 'Line' => [['Amount' => 3450.0, 'LinkedTxn' => [['TxnId' => '501', 'TxnType' => 'Invoice']]]]];
    $this->travelTo('2026-12-24 10:00:00');

    $r = api('POST', 'accounting/sync/run', ['company_id' => $this->ekasi])->assertOk()->json('data.result');
    expect($r)->toBe(['sent_invoices' => 1, 'sent_payments' => 1, 'brought_invoices' => 1, 'brought_payments' => 1, 'matched' => 0, 'issues' => 0]);
    $sent = collect(SyncFakes::$s['invoices'])->firstWhere('DocNumber', $here['number']);
    expect($sent['_requestid'])->toBe('uwh-'.$here['id'])->and($sent['GlobalTaxCalculation'])->toBe('TaxExcluded')
        ->and($sent['Line'][0]['SalesItemLineDetail'])->toMatchArray(['ItemRef' => ['value' => '1'], 'TaxCodeRef' => ['value' => '3']]);
    $payment = collect(SyncFakes::$s['payments'])->firstWhere('_requestid', 'uwh-pay-'.$this->ws->within(fn () => Payment::query()->where('invoice_id', $here['id'])->value('id')));
    expect($payment)->toMatchArray(['CustomerRef' => ['value' => $sent['CustomerRef']['value']], 'TotalAmt' => 500.0, 'DepositToAccountRef' => ['value' => '35']]);
    $brought = $this->ws->within(fn () => Invoice::query()->where('number', '1042')->first());
    $lines = $this->ws->within(fn () => DB::table('billing_invoice_lines')->where('invoice_id', $brought?->id)->orderBy('position')->pluck('vat_minor')->all());
    expect($brought?->total_minor)->toBe(345000)->and(array_map('intval', $lines))->toBe([30000, 15000])
        ->and((int) $this->ws->within(fn () => Payment::query()->where('invoice_id', $brought?->id)->sum('amount_minor')))->toBe(345000);

    expect(array_sum(api('POST', 'accounting/sync/run', ['company_id' => $this->ekasi])->json('data.result')))->toBe(0);
    expect(collect(SyncFakes::$s['requests'])->filter(fn ($q) => str_starts_with($q, 'POST') && str_contains($q, '/invoice'))->count())->toBe(1);
});
