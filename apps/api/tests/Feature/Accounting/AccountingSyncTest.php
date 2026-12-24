<?php

declare(strict_types=1);

use App\Modules\Accounting\Models\SyncConnection;
use App\Modules\Accounting\Models\SyncLink;
use App\Modules\Accounting\Services\Sync\MoveOver;
use App\Modules\Audit\Models\AuditEvent;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Support\Workspace;

/*
 * Sprint 36A (ADR-0099): two-way sync with Xero. A small fake Xero keeps
 * contacts, invoices and payments, so a run can be checked from both sides.
 */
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
    AccountingSyncFakeXero::$x = ['contacts' => [], 'invoices' => [], 'credit_notes' => [], 'payments' => [], 'refuse' => null, 'seq' => 0, 'tokens' => 0];
    Http::fake(fn (Request $r) => fakeXero($r));
});

/** The fake Xero's records, shared between the test and the faked HTTP calls. */
final class AccountingSyncFakeXero
{
    /** @var array<string, mixed> */
    public static array $x = [];
}

/** A small in-memory Xero: just enough of the Accounting API for the sync. */
function fakeXero(Request $r)
{
    $x = &AccountingSyncFakeXero::$x;
    $url = $r->url();
    $path = (string) parse_url($url, PHP_URL_PATH);
    parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
    $id = function () use (&$x): string {
        $x['seq']++;

        return sprintf('00000000-0000-4000-8000-%012d', $x['seq']);
    };
    $since = $r->hasHeader('If-Modified-Since') ? strtotime($r->header('If-Modified-Since')[0].'Z') : null;
    if (str_contains($url, 'identity.xero.com/connect/token')) {
        if (($x['signed_out'] ?? false) === true) {
            return Http::response(['error' => 'invalid_grant'], 400);
        }
        if (($r['grant_type'] ?? '') === 'client_credentials') {
            return Http::response(['error' => 'unauthorized_client'], 400);
        }
        $x['tokens']++;

        return Http::response(['access_token' => 'access-'.$x['tokens'], 'refresh_token' => 'refresh-'.$x['tokens'], 'expires_in' => 1800]);
    }
    if ($url === 'https://api.xero.com/connections') {
        return Http::response([['id' => 'c1', 'tenantId' => 'tenant-ekasi', 'tenantType' => 'ORGANISATION', 'tenantName' => 'Ekasi iT Solutions (Pty) Ltd']]);
    }
    if ($r->header('xero-tenant-id') !== ['tenant-ekasi']) {
        return Http::response(['Message' => 'wrong tenant'], 403);
    }
    $endpoint = basename($path);
    if ($endpoint === 'TrialBalance') {
        $row = fn (string $label, float $dr, float $cr) => ['RowType' => 'Row', 'Cells' => [['Value' => $label], ['Value' => '0.00'], ['Value' => '0.00'], ['Value' => number_format($dr, 2, '.', '')], ['Value' => number_format($cr, 2, '.', '')]]];

        return Http::response(['Reports' => [['ReportID' => 'TrialBalance', 'Rows' => [['RowType' => 'Header'], ['RowType' => 'Section', 'Title' => 'Revenue', 'Rows' => [$row('Sales (200)', 0, 90000)]],
            ['RowType' => 'Section', 'Title' => 'Assets', 'Rows' => [$row('Business Bank Account (090)', 60000, 0), $row('Accounts Receivable (610)', 25000, 0), $row('Office Equipment (720)', 15000, 0)]],
            ['RowType' => 'Section', 'Title' => 'Expenses', 'Rows' => [$row('Rent (469)', 20000, 0)]],
            ['RowType' => 'Section', 'Title' => 'Liabilities', 'Rows' => [$row('Accounts Payable (800)', 0, 30000), $row('Total', 120000, 120000)]]]]]]);
    }
    if ($r->method() === 'GET' && $endpoint === 'Accounts') {
        return Http::response(['Accounts' => [['AccountID' => 'acc-200', 'Code' => '200', 'Name' => 'Sales', 'Type' => 'REVENUE'], ['AccountID' => 'acc-fnb', 'Code' => '', 'Name' => 'FNB Business', 'Type' => 'BANK'],
            ['AccountID' => 'acc-400', 'Code' => '400', 'Name' => 'Advertising', 'Type' => 'EXPENSE']]]);
    }
    if ($endpoint === 'Contacts') {
        if ($r->method() === 'GET') {
            if (str_contains((string) ($q['where'] ?? ''), 'IsCustomer')) {
                return Http::response(['Contacts' => (int) ($q['page'] ?? 1) > 1 ? [] : $x['contacts']]);
            }
            preg_match('/Name=="(.*)"/', (string) ($q['where'] ?? ''), $m);

            return Http::response(['Contacts' => array_values(array_filter($x['contacts'], fn ($c) => $c['Name'] === ($m[1] ?? null)))]);
        }
        $c = ['ContactID' => $id(), ...$r['Contacts'][0]];
        $x['contacts'][] = $c;

        return Http::response(['Contacts' => [$c]]);
    }
    if ($endpoint === 'Invoices' || $endpoint === 'CreditNotes') {
        $key = $endpoint === 'Invoices' ? 'invoices' : 'credit_notes';
        if ($r->method() === 'GET') {
            $where = (string) ($q['where'] ?? '');
            $day = fn (string $op) => preg_match('/Date'.preg_quote($op, '/').'DateTime\((\d+),(\d+),(\d+)\)/', $where, $d) === 1 ? sprintf('%04d-%02d-%02d', $d[1], $d[2], $d[3]) : null;
            $list = array_values(array_filter($x[$key], fn ($i) => (! isset($q['InvoiceNumbers']) || $i['InvoiceNumber'] === $q['InvoiceNumbers']) && ($since === null || $i['_updated'] >= $since)
                && ($day('<') === null || (substr($i['DateString'], 0, 10) < $day('<') && $i['Status'] === 'AUTHORISED' && $i['AmountDue'] > 0))
                && ($day('>=') === null || (substr($i['DateString'], 0, 10) >= $day('>=') && substr($i['DateString'], 0, 10) <= $day('<=') && in_array($i['Status'], ['AUTHORISED', 'PAID'], true)))));

            return Http::response(['Invoices' => (int) ($q['page'] ?? 1) > 1 ? [] : $list]);
        }
        if ($x['refuse'] !== null) {
            return Http::response(['ErrorNumber' => 10, 'Type' => 'ValidationException', 'Elements' => [['ValidationErrors' => [['Message' => $x['refuse']]]]]], 400);
        }
        $idem = $r->header('Idempotency-Key')[0] ?? null;
        foreach ($x[$key] as $existing) {
            if ($idem !== null && ($existing['_idem'] ?? null) === $idem) {
                return Http::response([$endpoint => [$existing]]);
            }
        }
        $in = $r[$endpoint][0];
        $net = array_sum(array_map(fn ($l) => $l['UnitAmount'] * $l['Quantity'], $in['LineItems']));
        $tax = array_sum(array_column($in['LineItems'], 'TaxAmount'));
        $doc = [($key === 'invoices' ? 'InvoiceID' : 'CreditNoteID') => $id(), 'InvoiceNumber' => $in['InvoiceNumber'] ?? $in['CreditNoteNumber'], 'Type' => $in['Type'], 'Status' => 'AUTHORISED',
            'Contact' => $in['Contact'], 'DateString' => $in['Date'].'T00:00:00', 'LineAmountTypes' => 'Exclusive', 'Total' => round($net + $tax, 2), 'AmountDue' => round($net + $tax, 2),
            'LineItems' => $in['LineItems'], '_idem' => $idem, '_updated' => time(), '_in' => $in];
        $x[$key][] = $doc;

        return Http::response([$endpoint => [$doc]]);
    }
    if ($endpoint === 'Payments') {
        if ($r->method() === 'GET') {
            return Http::response(['Payments' => (int) ($q['page'] ?? 1) > 1 ? [] : array_values(array_filter($x['payments'], fn ($p) => $since === null || $p['_updated'] >= $since))]);
        }
        $in = $r['Payments'][0];
        foreach ($x['invoices'] as $n => $inv) {
            if ($inv['InvoiceID'] === $in['Invoice']['InvoiceID']) {
                if ($in['Amount'] > $inv['AmountDue'] + 0.001) {
                    return Http::response(['Elements' => [['ValidationErrors' => [['Message' => 'Payment amount exceeds the amount outstanding on this document']]]]], 400);
                }
                $x['invoices'][$n]['AmountDue'] = round($inv['AmountDue'] - $in['Amount'], 2);
                $p = ['PaymentID' => $id(), 'Invoice' => ['InvoiceID' => $inv['InvoiceID'], 'InvoiceNumber' => $inv['InvoiceNumber']], 'Amount' => $in['Amount'], 'Date' => '/Date('.(strtotime($in['Date'].' UTC') * 1000).'+0000)/',
                    'Status' => 'AUTHORISED', 'Reference' => $in['Reference'] ?? null, 'Account' => $in['Account'], '_updated' => time()];
                $x['payments'][] = $p;

                return Http::response(['Payments' => [$p]]);
            }
        }

        return Http::response(['Elements' => [['ValidationErrors' => [['Message' => 'Invoice could not be found']]]]], 400);
    }

    return Http::response(['Message' => 'not faked: '.$r->method().' '.$url], 404);
}

/** An invoice made in (fake) Xero by someone there. */
function madeInXero(string $number, int $rand, string $date, string $contact = 'Sizwe Builders'): string
{
    $x = &AccountingSyncFakeXero::$x;
    $x['seq']++;
    $id = sprintf('00000000-0000-4000-9000-%012d', $x['seq']);
    $x['invoices'][] = ['InvoiceID' => $id, 'InvoiceNumber' => $number, 'Type' => 'ACCREC', 'Status' => 'AUTHORISED', 'Contact' => ['ContactID' => 'xc-'.$x['seq'], 'Name' => $contact, 'EmailAddress' => 'accounts@sizwe.co.za'],
        'DateString' => $date.'T00:00:00', 'DueDateString' => $date.'T00:00:00', 'LineAmountTypes' => 'Exclusive', 'Total' => $rand * 1.15, 'AmountDue' => $rand * 1.15,
        'LineItems' => [['Description' => 'Network audit', 'LineAmount' => $rand, 'TaxAmount' => round($rand * 0.15, 2), 'TaxType' => 'OUTPUT']], '_updated' => time()];

    return $id;
}

function paidInXero(string $invoiceId, float $amount, string $date): void
{
    $x = &AccountingSyncFakeXero::$x;
    $x['seq']++;
    foreach ($x['invoices'] as $n => $inv) {
        if ($inv['InvoiceID'] === $invoiceId) {
            $x['invoices'][$n]['AmountDue'] = round($inv['AmountDue'] - $amount, 2);
        }
    }
    $x['payments'][] = ['PaymentID' => sprintf('00000000-0000-4000-a000-%012d', $x['seq']), 'Invoice' => ['InvoiceID' => $invoiceId], 'Amount' => $amount,
        'Date' => '/Date('.(strtotime($date.' UTC') * 1000).'+0000)/', 'Status' => 'AUTHORISED', 'Reference' => 'EFT', '_updated' => time()];
}

function issueHere(object $t, int $rand, string $on): array
{
    $t->travelTo($on.' 09:00:00');
    $i = api('POST', 'billing/invoices', ['company_id' => $t->ekasi, 'client_id' => $t->client['id']])->assertCreated()->json('data');
    api('PUT', "billing/invoices/{$i['id']}", ['bill_to' => ['name' => 'Orlando Clinic', 'address' => '1 Mahalefele Road'],
        'lines' => [['kind' => 'item', 'description' => 'Access points', 'quantity_milli' => 1000, 'unit_price_minor' => $rand * 100]]])->assertOk();

    return api('POST', "billing/invoices/{$i['id']}/issue")->assertOk()->json('data');
}

function connectXero(object $t): void
{
    api('PUT', 'integrations/xero', ['company_id' => $t->ekasi, 'values' => ['client_id' => strtoupper(str_repeat('ab12', 8)), 'client_secret' => 'x'.'secret']])->assertOk()->assertJsonPath('data.status', 'connected');
    $url = api('POST', 'accounting/sync/connect', ['company_id' => $t->ekasi, 'provider' => 'xero', 'redirect_uri' => $t->origin.'/accounting/sync-return'])->assertOk()->json('data.url');
    parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
    api('POST', 'accounting/sync/complete', ['code' => 'code-1', 'state' => $q['state']])->assertOk()->assertJsonPath('data.status', 'setup');
    api('PUT', 'accounting/sync/settings', ['company_id' => $t->ekasi, 'start_on' => '2026-12-01', 'send' => true, 'bring' => true, 'sales_account' => '200',
        'bank_account' => 'acc-fnb', 'bank_account_name' => 'FNB Business'])->assertOk()->assertJsonPath('data.connection.status', 'connected');
}

it('connects a company to its Xero organisation with granular scopes, and sets what syncs', function (): void {
    api('PUT', 'integrations/xero', ['company_id' => $this->ekasi, 'values' => ['client_id' => strtoupper(str_repeat('ab12', 8)), 'client_secret' => 'x'.'secret']])->assertOk()
        ->assertJsonPath('data.status', 'connected');
    api('GET', 'accounting/sync?company_id='.$this->ekasi)->assertOk()->assertJsonPath('data.connection', null)->assertJsonPath('data.available.0.keys_connected', true);
    api('POST', 'accounting/sync/connect', ['company_id' => $this->ekasi, 'provider' => 'xero', 'redirect_uri' => 'https://evil.example/accounting/sync-return'])->assertUnprocessable();
    $url = api('POST', 'accounting/sync/connect', ['company_id' => $this->ekasi, 'provider' => 'xero', 'redirect_uri' => $this->origin.'/accounting/sync-return'])->assertOk()->json('data.url');
    expect($url)->toStartWith('https://login.xero.com/identity/connect/authorize?')->toContain('accounting.invoices%20accounting.payments')->not->toContain('accounting.transactions')
        ->toContain('code_challenge_method=S256');
    parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
    api('POST', 'accounting/sync/complete', ['code' => 'code-1', 'state' => $q['state']])->assertOk()->assertJsonPath('data.status', 'setup')->assertJsonPath('data.organisations', []);
    api('POST', 'accounting/sync/complete', ['code' => 'code-1', 'state' => $q['state']])->assertUnprocessable(); // used once
    Http::assertSent(fn (Request $r) => $r->url() === 'https://identity.xero.com/connect/token' && ($r['grant_type'] ?? null) === 'authorization_code' && strlen((string) ($r['code_verifier'] ?? '')) === 64);

    $accounts = api('GET', 'accounting/sync/accounts?company_id='.$this->ekasi)->assertOk()->json('data');
    expect($accounts['sales'])->toBe([['code' => '200', 'name' => '200 · Sales']])->and($accounts['bank'])->toBe([['id' => 'acc-fnb', 'name' => 'FNB Business']]);
    api('PUT', 'accounting/sync/settings', ['company_id' => $this->ekasi, 'start_on' => '2026-12-01', 'send' => true, 'bring' => true])->assertUnprocessable()
        ->assertJsonPath('detail', 'Choose the income account and the bank account to use for what’s sent.');
    $s = api('PUT', 'accounting/sync/settings', ['company_id' => $this->ekasi, 'start_on' => '2026-12-01', 'send' => true, 'bring' => true, 'sales_account' => '200',
        'bank_account' => 'acc-fnb', 'bank_account_name' => 'FNB Business'])->assertOk()->json('data.connection');
    expect($s)->toMatchArray(['provider_name' => 'Xero', 'organisation' => 'Ekasi iT Solutions (Pty) Ltd', 'status' => 'connected', 'bank_account_name' => 'FNB Business']);
    $stored = $this->ws->within(fn () => DB::table('acc_sync_connections')->value('refresh_token'));
    expect($stored)->not->toContain('refresh-'); // encrypted at rest
    expect($this->ws->within(fn () => AuditEvent::query()->whereIn('action', ['accounting.sync.connected', 'accounting.sync.configured'])->count()))->toBe(2);
});

it('sends invoices and payments made here to Xero, and brings Xero’s here, without capturing anything twice', function (): void {
    connectXero($this);
    $here = issueHere($this, 1000, '2026-12-05');                 // R 1 150 incl. VAT
    api('POST', "billing/invoices/{$here['id']}/payments", ['amount_minor' => 50000, 'method' => 'eft', 'received_on' => '2026-12-06'])->assertCreated();
    $old = issueHere($this, 300, '2026-11-20');                   // before the start date: stays here only
    $xeroInv = madeInXero('X-1001', 2000, '2026-12-10');          // R 2 300 incl. VAT
    paidInXero($xeroInv, 2300.00, '2026-12-12');
    $this->travelTo('2026-12-24 10:00:00');

    $r = api('POST', 'accounting/sync/run', ['company_id' => $this->ekasi])->assertOk()->json('data');
    expect($r['result'])->toBe(['sent_invoices' => 1, 'sent_payments' => 1, 'brought_invoices' => 1, 'brought_payments' => 1, 'matched' => 0, 'issues' => 0]);

    // In Xero: our invoice with our number, the contact, and the payment into FNB.
    $sent = collect(AccountingSyncFakeXero::$x['invoices'])->firstWhere('InvoiceNumber', $here['number']);
    expect($sent['_in'])->toMatchArray(['Type' => 'ACCREC', 'Status' => 'AUTHORISED', 'Date' => '2026-12-05', 'DueDate' => '2027-01-04', 'LineAmountTypes' => 'Exclusive'])
        ->and($sent['_in']['LineItems'][0])->toMatchArray(['Description' => 'Access points', 'UnitAmount' => 1000.0, 'AccountCode' => '200', 'TaxType' => 'OUTPUT', 'TaxAmount' => 150.0])
        ->and($sent['_idem'])->toBe('uwh-'.$here['id'])
        ->and(collect(AccountingSyncFakeXero::$x['contacts'])->pluck('Name')->all())->toBe(['Orlando Clinic'])
        ->and($sent['AmountDue'])->toBe(650.0)
        ->and(collect(AccountingSyncFakeXero::$x['payments'])->firstWhere('Invoice.InvoiceID', $sent['InvoiceID'])['Account'])->toBe(['AccountID' => 'acc-fnb'])
        ->and(collect(AccountingSyncFakeXero::$x['invoices'])->pluck('InvoiceNumber')->all())->not->toContain($old['number']);

    // Here: Xero's invoice, issued with its number, paid, and in the books.
    $brought = $this->ws->within(fn () => Invoice::query()->where('number', 'X-1001')->first());
    expect($brought?->status)->toBe('issued')->and($brought?->total_minor)->toBe(230000)->and($brought?->bill_to['name'])->toBe('Sizwe Builders')
        ->and((int) $this->ws->within(fn () => Payment::query()->where('invoice_id', $brought?->id)->sum('amount_minor')))->toBe(230000)
        ->and($this->ws->within(fn () => DB::table('acc_entries')->where('kind', 'invoice')->where('memo', 'like', '%X-1001%')->count()))->toBe(1);

    // Again: nothing new either way.
    $again = api('POST', 'accounting/sync/run', ['company_id' => $this->ekasi])->assertOk()->json('data');
    expect($again['result'])->toBe(['sent_invoices' => 0, 'sent_payments' => 0, 'brought_invoices' => 0, 'brought_payments' => 0, 'matched' => 0, 'issues' => 0])
        ->and(count(AccountingSyncFakeXero::$x['invoices']))->toBe(2)->and(count(AccountingSyncFakeXero::$x['payments']))->toBe(2)
        ->and($this->ws->within(fn () => Invoice::query()->count()))->toBe(3)
        ->and($again['counts'])->toBe(['sent_invoices' => 1, 'sent_payments' => 1, 'brought_invoices' => 1, 'brought_payments' => 1, 'matched' => 0]);

    // A later payment in Xero on our invoice comes here; a credit note here goes there.
    paidInXero($sent['InvoiceID'], 650.00, '2026-12-23');
    $cn = api('POST', "billing/invoices/{$here['id']}/credit")->assertCreated()->json('data');
    $third = api('POST', 'accounting/sync/run', ['company_id' => $this->ekasi])->assertOk()->json('data.result');
    expect($third)->toMatchArray(['brought_payments' => 1, 'sent_invoices' => 0]) // the credit note is still a draft
        ->and((int) $this->ws->within(fn () => Payment::query()->where('invoice_id', $here['id'])->sum('amount_minor')))->toBe(115000);
    expect($cn['status'])->toBe('draft');
});

it('matches what was captured in both systems before syncing instead of copying it', function (): void {
    connectXero($this);
    $here = issueHere($this, 1000, '2026-12-05');
    $twin = madeInXero($here['number'], 1000, '2026-12-05', 'Orlando Clinic'); // same number and total
    $this->travelTo('2026-12-08 12:00:00');
    api('POST', "billing/invoices/{$here['id']}/payments", ['amount_minor' => 115000, 'method' => 'eft', 'received_on' => '2026-12-08'])->assertCreated();
    paidInXero($twin, 1150.00, '2026-12-08');
    $this->travelTo('2026-12-24 10:00:00');

    $r = api('POST', 'accounting/sync/run', ['company_id' => $this->ekasi])->assertOk()->json('data');
    expect($r['result'])->toMatchArray(['sent_invoices' => 0, 'brought_invoices' => 0, 'sent_payments' => 0, 'brought_payments' => 0, 'matched' => 2])
        ->and(count(AccountingSyncFakeXero::$x['invoices']))->toBe(1)->and(count(AccountingSyncFakeXero::$x['payments']))->toBe(1)
        ->and($this->ws->within(fn () => Invoice::query()->count()))->toBe(1)
        ->and($r['activity'][0]['origin'])->toBe('both');
});

it('lists what needs a look: refused by Xero, voided in Xero, too much paid there; dismissing hides it', function (): void {
    connectXero($this);
    AccountingSyncFakeXero::$x['refuse'] = 'Account code \'200\' has been archived.';
    $here = issueHere($this, 1000, '2026-12-05');
    $this->travelTo('2026-12-24 10:00:00');
    $r = api('POST', 'accounting/sync/run', ['company_id' => $this->ekasi])->assertOk()->json('data');
    expect($r['issues'][0])->toMatchArray(['kind' => 'send_failed', 'label' => $here['number'], 'message' => 'Xero didn’t take it: Account code \'200\' has been archived.']);

    // Fixed in Xero: the next run sends it and the item goes away.
    AccountingSyncFakeXero::$x['refuse'] = null;
    $r = api('POST', 'accounting/sync/run', ['company_id' => $this->ekasi])->assertOk()->json('data');
    expect($r['result']['sent_invoices'])->toBe(1)->and($r['issues'])->toBe([]);

    // Voided in Xero after it was sent.
    $this->travelTo('2026-12-24 11:00:00');
    foreach (AccountingSyncFakeXero::$x['invoices'] as $n => $i) {
        AccountingSyncFakeXero::$x['invoices'][$n]['Status'] = 'VOIDED';
        AccountingSyncFakeXero::$x['invoices'][$n]['_updated'] = time();
    }
    $r = api('POST', 'accounting/sync/run', ['company_id' => $this->ekasi])->assertOk()->json('data');
    expect($r['issues'][0])->toMatchArray(['kind' => 'voided_there', 'message' => 'Voided in Xero. If nothing is owed any more, make a credit note for it here.']);
    api('DELETE', 'accounting/sync/issues/'.$r['issues'][0]['id'].'?company_id='.$this->ekasi)->assertNoContent();
    $this->travelTo('2026-12-24 12:00:00');
    foreach (AccountingSyncFakeXero::$x['invoices'] as $n => $i) {
        AccountingSyncFakeXero::$x['invoices'][$n]['_updated'] = time();
    }
    expect(api('POST', 'accounting/sync/run', ['company_id' => $this->ekasi])->json('data.issues'))->toBe([]); // dismissed stays dismissed
});

it('asks to reconnect when Xero signs the company out, and keeps links after disconnecting', function (): void {
    connectXero($this);
    issueHere($this, 1000, '2026-12-05');
    $this->travelTo('2026-12-24 10:00:00');
    api('POST', 'accounting/sync/run', ['company_id' => $this->ekasi])->assertOk();
    AccountingSyncFakeXero::$x['signed_out'] = true;
    api('POST', 'accounting/sync/run', ['company_id' => $this->ekasi])->assertStatus(401)->assertJsonPath('title', 'Sign in to Xero again');
    expect(api('GET', 'accounting/sync?company_id='.$this->ekasi)->json('data.connection.status'))->toBe('reconnect');
    api('DELETE', 'accounting/sync?company_id='.$this->ekasi)->assertNoContent();
    expect($this->ws->within(fn () => SyncConnection::query()->count()))->toBe(0)
        ->and($this->ws->within(fn () => SyncLink::query()->where('kind', 'invoice')->count()))->toBe(1);
});

it('syncs by itself on schedule, and keeps each company’s sync to itself', function (): void {
    connectXero($this);
    issueHere($this, 1000, '2026-12-05');
    $this->travelTo('2026-12-24 10:00:00');
    $events = collect(app(Schedule::class)->events())->map(fn ($e) => $e->command)->implode(' ');
    expect($events)->toContain('accounting:run-syncs');
    Cache::flush();
    $this->artisan('accounting:run-syncs')->assertSuccessful();
    expect(collect(AccountingSyncFakeXero::$x['invoices'])->count())->toBe(1);

    // Staff without the books see nothing; another group sees nothing, even in the database.
    $staff = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    actAs($this->ws, $staff);
    api('GET', 'accounting/sync?company_id='.$this->ekasi)->assertForbidden();
    $other = Workspace::create('Other Group', ['Other Co']);
    expect($other->within(fn () => SyncConnection::query()->count()))->toBe(0)
        ->and($other->within(fn () => SyncLink::query()->count()))->toBe(0)
        ->and($other->within(fn () => DB::table('acc_sync_issues')->count()))->toBe(0);
});

it('moves a company over from Xero: customers, unpaid invoices from before the start, opening balances, and a month side by side', function (): void {
    connectXero($this);
    AccountingSyncFakeXero::$x['contacts'] = [['ContactID' => 'xc-1', 'Name' => 'Sizwe Builders', 'EmailAddress' => 'accounts@sizwe.co.za'], ['ContactID' => 'xc-2', 'Name' => 'Thando Plumbing']];
    // The books here start on 1 March 2026; Xero has an invoice from February still half owed, and a paid one.
    $feb = madeInXero('INV-0090', 1000, '2026-02-20');
    foreach (AccountingSyncFakeXero::$x['invoices'] as $n => $i) {
        if ($i['InvoiceID'] === $feb) {
            AccountingSyncFakeXero::$x['invoices'][$n]['AmountDue'] = 575.0;
        }
    }
    $paid = madeInXero('INV-0091', 500, '2026-02-25');
    foreach (AccountingSyncFakeXero::$x['invoices'] as $n => $i) {
        if ($i['InvoiceID'] === $paid) {
            AccountingSyncFakeXero::$x['invoices'][$n]['AmountDue'] = 0.0;
            AccountingSyncFakeXero::$x['invoices'][$n]['Status'] = 'PAID';
        }
    }

    expect(api('POST', 'accounting/move-over/customers', ['company_id' => $this->ekasi])->assertOk()->json('data.brought'))->toBe(2);
    expect(api('POST', 'accounting/move-over/invoices', ['company_id' => $this->ekasi])->assertOk()->json('data'))->toBe(['brought' => 1, 'owed_minor' => 57500]);
    $inv = $this->ws->within(fn () => Invoice::query()->where('number', 'INV-0090')->first());
    expect($inv?->total_minor)->toBe(115000)->and((int) $this->ws->within(fn () => Payment::query()->where('invoice_id', $inv?->id)->sum('amount_minor')))->toBe(57500)
        // Before the books start: covered by the opening balances, not posted again.
        ->and($this->ws->within(fn () => DB::table('acc_entries')->where('memo', 'like', '%INV-0090%')->count()))->toBe(0);
    expect(api('POST', 'accounting/move-over/invoices', ['company_id' => $this->ekasi])->json('data.brought'))->toBe(0); // only once

    // Opening balances from Xero's trial balance on 28 February, matched by name; last year's income and costs go to retained earnings.
    $p = api('GET', 'accounting/move-over/opening-balances?company_id='.$this->ekasi)->assertOk()->json('data');
    expect($p['as_at'])->toBe('2026-02-28')->and($p['debits_minor'])->toBe($p['credits_minor'])->and(count($p['rows']))->toBe(6);
    $sales = collect($p['rows'])->firstWhere('name', 'Sales');
    expect($sales)->toMatchArray(['code' => '200', 'amount_minor' => -9000000, 'folds' => true]);
    $acc = fn (string $code): string => (string) $this->ws->within(fn () => DB::table('acc_accounts')->where('company_id', $this->ekasi)->where('code', $code)->value('id'));
    $rows = [['account_id' => $acc('4000'), 'amount_minor' => -9000000], ['account_id' => $acc('1000'), 'amount_minor' => 6000000], ['account_id' => $acc('1100'), 'amount_minor' => 2500000],
        ['account_id' => $acc('1500'), 'amount_minor' => 1500000], ['account_id' => $acc('6500'), 'amount_minor' => 2000000], ['account_id' => $acc('2000'), 'amount_minor' => -3000000]];
    api('PUT', 'accounting/move-over/opening-balances', ['company_id' => $this->ekasi, 'rows' => $rows])->assertOk();
    $opening = api('GET', 'accounting/opening-balances?company_id='.$this->ekasi)->assertOk()->json('data');
    $by = collect($opening['lines'])->keyBy('account_id');
    $retained = (string) $this->ws->within(fn () => DB::table('acc_accounts')->where('company_id', $this->ekasi)->where('system_key', 'retained_earnings')->value('id'));
    expect($by[$acc('1000')]['debit_minor'])->toBe(6000000)->and($by[$acc('2000')]['credit_minor'])->toBe(3000000)
        ->and($by[$retained]['credit_minor'])->toBe(7000000)->and($by->has($acc('4000')))->toBeFalse();

    // December side by side: one in both, one only here, one only in Xero.
    $here = issueHere($this, 1000, '2026-12-05');
    madeInXero($here['number'], 1000, '2026-12-05', 'Orlando Clinic');
    madeInXero('X-2001', 400, '2026-12-15');
    issueHere($this, 200, '2026-12-18');
    $this->travelTo('2026-12-24 10:00:00');
    $cmp = api('GET', 'accounting/move-over/compare?company_id='.$this->ekasi.'&month=2026-12')->assertOk()->json('data');
    expect($cmp)->toMatchArray(['month' => 'December 2026', 'matched' => 1, 'in_step' => false])
        ->and($cmp['here'])->toBe(['count' => 2, 'total_minor' => 138000])
        ->and(array_column($cmp['only_there'], 'number'))->toBe(['X-2001'])
        ->and(count($cmp['only_here']))->toBe(1);
});

it('reads a trial balance file from any system and keeps the move-over to people who may', function (): void {
    $csv = "Account Code,Account Name,Debit,Credit\n1000,Bank,\"60,000.00\",\n2000,Trade creditors,,30000\n9999,Something else,,30000\nTotal,,60000,60000\n";
    $p = $this->post($this->ws->url('accounting/move-over/opening-balances/file'), ['company_id' => $this->ekasi, 'file' => UploadedFile::fake()->createWithContent('tb.csv', $csv)],
        ['Origin' => $this->origin, 'Accept' => 'application/json'])->assertOk()->json('data');
    expect(array_column($p['rows'], 'amount_minor'))->toBe([6000000, -3000000, -3000000])->and($p['unmatched'])->toBe(1)
        ->and(collect($p['rows'])->firstWhere('code', '1000')['matched_by'])->toBe('code');
    expect(MoveOver::parseTrialBalance("Account;Balance\nSales (200);-1 500,00\n"))->toBe([['code' => '200', 'name' => 'Sales', 'amount_minor' => -150000]]);

    $staff = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    actAs($this->ws, $staff);
    api('PUT', 'accounting/move-over/opening-balances', ['company_id' => $this->ekasi, 'rows' => [['account_id' => (string) Str::uuid(), 'amount_minor' => 1]]])->assertForbidden();
    api('POST', 'accounting/move-over/customers', ['company_id' => $this->ekasi])->assertForbidden();
});
