<?php

declare(strict_types=1);

use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\BankLine;
use App\Modules\Accounting\Models\Entry;
use App\Modules\Accounting\Models\Line;
use App\Modules\Billing\Models\Payment;
use App\Modules\Purchasing\Models\Supplier;
use App\Modules\Purchasing\Models\SupplierInvoice;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * Sprint 33B (ADR-0091): matching bank lines to the books.
 */
beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    $this->travelTo('2026-12-24 10:00:00');
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->finance = $this->ws->addMember('finance', 'Ekasi iT Solutions');
    actAs($this->ws, $this->ws->owner);
    api('PUT', 'billing/settings', ['company_id' => $this->ekasi, 'vat_registered' => true, 'vat_number' => '4123456789', 'invoice_prefix' => 'EKA-INV',
        'credit_prefix' => 'EKA-CN', 'invoice_due_days' => 14])->assertOk();
    $this->client = api('POST', 'clients', ['name' => 'Orlando Clinic', 'home_company_id' => $this->ekasi])->assertCreated()->json('data');
    api('POST', 'accounting/books', ['company_id' => $this->ekasi, 'industry' => 'services', 'year_end_month' => 2, 'starts_on' => '2026-03-01'])->assertCreated();
    $this->bank = api('POST', 'accounting/bank-accounts', ['company_id' => $this->ekasi, 'bank' => 'fnb', 'name' => 'FNB Business'])->json('data.id');
    actAs($this->ws, $this->finance);
    $this->acc = fn (string $code): string => (string) $this->ws->within(fn () => Account::query()->where('company_id', $this->ekasi)->where('code', $code)->value('id'));
    $this->code = fn (string $id): string => (string) $this->ws->within(fn () => Account::query()->whereKey($id)->value('code'));
    $this->entryLines = fn (string $entryId): array => $this->ws->within(fn () => Line::query()->where('entry_id', $entryId)->get()
        ->map(fn (Line $l): array => [($this->code)($l->account_id), $l->debit_minor, $l->credit_minor])->sortBy(fn ($r) => $r[0])->values()->all());
});

function bring(string $bank, string $csv): array
{
    return test()->post(test()->ws->url("accounting/bank-accounts/{$bank}/import"), ['file' => UploadedFile::fake()->createWithContent('s.csv', "Date,Amount,Description\n".$csv)],
        ['Origin' => test()->origin, 'Accept' => 'application/json'])->assertCreated()->json('data');
}

function lineId(string $bank, string $search): string
{
    return (string) api('GET', "accounting/bank-accounts/{$bank}/lines?search=".urlencode($search))->json('data.0.id');
}

function invoiceFor(object $t, int $rand): array
{
    $i = api('POST', 'billing/invoices', ['company_id' => $t->ekasi, 'client_id' => $t->client['id']])->assertCreated()->json('data');
    api('PUT', "billing/invoices/{$i['id']}", ['bill_to' => ['name' => 'Orlando Clinic', 'address' => '1 Mahalefele Road'],
        'lines' => [['kind' => 'item', 'description' => 'Access points', 'quantity_milli' => 1000, 'unit_price_minor' => $rand * 100]]])->assertOk();

    return api('POST', "billing/invoices/{$i['id']}/issue")->assertOk()->json('data');
}

it('suggests the client invoice named in the line, records the payment and posts it to this bank, and undoes it', function (): void {
    $inv = invoiceFor($this, 1000); // R 1 150 with VAT
    bring($this->bank, "2026/12/20,1150.00,MAGTAPE CREDIT ORLANDO CLINIC {$inv['number']}\n2026/12/21,1150.00,DEPOSIT\n");
    $line = lineId($this->bank, 'ORLANDO');

    $s = api('GET', "accounting/bank-lines/{$line}/suggestions")->assertOk()->json('data');
    expect($s[0])->toMatchArray(['type' => 'invoice', 'ref' => $inv['id'], 'sure' => true])->and($s[0]['label'])->toBe("Payment for {$inv['number']} · Orlando Clinic");
    // The bare deposit of the same amount is only a "maybe".
    expect(api('GET', 'accounting/bank-lines/'.lineId($this->bank, 'DEPOSIT').'/suggestions')->json('data.0.sure'))->toBeFalse();

    $m = api('POST', "accounting/bank-lines/{$line}/match", ['type' => 'invoice', 'ref' => $inv['id']])->assertOk()->json('data');
    expect($m['status'])->toBe('matched')->and(($this->entryLines)($m['entry_id']))->toBe([['1000', 115000, 0], ['1100', 0, 115000]]);
    expect((int) $this->ws->within(fn () => Payment::query()->where('invoice_id', $inv['id'])->sum('amount_minor')))->toBe(115000);
    // The payment event finds the entry already there: nothing is posted twice.
    expect($this->ws->within(fn () => Entry::query()->where('kind', 'payment')->count()))->toBe(1);
    // The invoice is no longer owed, so the deposit has nothing to match.
    expect(api('GET', 'accounting/bank-lines/'.lineId($this->bank, 'DEPOSIT').'/suggestions')->json('data'))->toBe([]);

    api('POST', "accounting/bank-lines/{$line}/unmatch")->assertOk()->assertJsonPath('data.status', 'new');
    expect($this->ws->within(fn () => Payment::query()->where('invoice_id', $inv['id'])->count()))->toBe(0);
    expect($this->ws->within(fn () => Entry::query()->where('kind', 'reversal')->count()))->toBe(1);
    expect(api('GET', "accounting/bank-lines/{$line}/suggestions")->json('data.0.type'))->toBe('invoice');
});

it('matches an amount already in the books by itself when the statement comes in', function (): void {
    $inv = invoiceFor($this, 1000);
    api('POST', "billing/invoices/{$inv['id']}/payments", ['amount_minor' => 115000, 'method' => 'eft', 'received_on' => '2026-12-18'])->assertCreated();
    $r = bring($this->bank, "2026/12/19,1150.00,PAYMENT RECEIVED\n2026/12/19,-50.00,SERVICE FEE\n");
    expect($r['auto_matched'])->toBe(1);
    $lines = api('GET', "accounting/bank-accounts/{$this->bank}/lines?status=matched")->json('data');
    expect($lines)->toHaveCount(1)->and($lines[0]['match_type'])->toBe('existing');
});

it('pays supplier invoices, in parts too, and never more than is owed', function (): void {
    $si = $this->ws->within(function () {
        $supplier = Supplier::query()->create(['name' => 'Rectron', 'company_ids' => [$this->ekasi]]);

        return SupplierInvoice::query()->create(['company_id' => $this->ekasi, 'reference' => 'SI-1', 'status' => SupplierInvoice::CONFIRMED, 'source' => 'upload',
            'supplier_id' => $supplier->id, 'supplier_name' => 'Rectron', 'invoice_number' => 'INV-77812', 'invoice_date' => '2026-12-10', 'vat_charged' => true,
            'subtotal_minor' => 100000, 'vat_minor' => 15000, 'total_minor' => 115000, 'read' => [], 'file_path' => 'x', 'file_name' => 'x.pdf', 'file_mime' => 'application/pdf', 'file_size' => 1]);
    });
    bring($this->bank, "2026/12/15,-500.00,FNB APP PAYMENT TO RECTRON INV-77812\n2026/12/22,-650.00,FNB APP PAYMENT TO RECTRON\n2026/12/23,-900.00,FNB APP PAYMENT TO RECTRON AGAIN\n");
    $first = lineId($this->bank, 'INV-77812');
    expect(api('GET', "accounting/bank-lines/{$first}/suggestions")->json('data.0'))->toMatchArray(['type' => 'supplier_invoice', 'label' => 'Part paying Rectron invoice INV-77812', 'sure' => false]);
    $m = api('POST', "accounting/bank-lines/{$first}/match", ['type' => 'supplier_invoice', 'ref' => $si->id])->assertOk()->json('data');
    expect(($this->entryLines)($m['entry_id']))->toBe([['1000', 0, 50000], ['2000', 50000, 0]]);

    // The rest (R 650) by name and exact amount is sure; R 900 is more than is owed.
    $s = collect(api('GET', "accounting/bank-accounts/{$this->bank}/lines?status=new")->json('data'))->keyBy('amount_minor');
    expect($s[-65000]['best'])->toMatchArray(['type' => 'supplier_invoice', 'sure' => true]);
    expect($s[-90000]['best'])->toBeNull();
    api('POST', "accounting/bank-lines/{$s[-90000]['id']}/match", ['type' => 'supplier_invoice', 'ref' => $si->id])->assertUnprocessable();
    api('POST', "accounting/bank-lines/{$s[-65000]['id']}/match", ['type' => 'supplier_invoice', 'ref' => $si->id])->assertOk();
});

it('puts a line to an account with VAT, saves a rule, and the rule matches next month by itself', function (): void {
    bring($this->bank, "2026/11/27,-1299.00,DEBIT ORDER TELKOM 0821234567\n");
    $line = lineId($this->bank, 'TELKOM');
    $m = api('POST', "accounting/bank-lines/{$line}/match", ['type' => 'account', 'account_id' => ($this->acc)('6300'), 'vat' => true, 'rule' => ['contains' => 'TELKOM']])->assertOk()->json('data');
    expect($m['match_type'])->toBe('rule');
    expect(($this->entryLines)($m['entry_id']))->toBe([['1000', 0, 129900], ['1200', 16943, 0], ['6300', 112957, 0]]);
    $rules = api('GET', 'accounting/bank-rules?company_id='.$this->ekasi)->assertOk()->json('data');
    expect($rules)->toHaveCount(1)->and($rules[0])->toMatchArray(['contains' => 'TELKOM', 'direction' => 'out', 'vat' => true, 'auto' => true]);

    $r = bring($this->bank, "2026/12/27,-1299.00,DEBIT ORDER TELKOM 0821234567\n2026/12/27,1299.00,TELKOM REFUND\n");
    expect($r['auto_matched'])->toBe(1); // money in doesn't fit an "out" rule
    expect($this->ws->within(fn () => DB::table('acc_bank_rules')->value('times_used')))->toBe(1);
});

it('matches money moved between two of the company’s bank accounts as one transfer', function (): void {
    actAs($this->ws, $this->ws->owner);
    $savings = api('POST', 'accounting/bank-accounts', ['company_id' => $this->ekasi, 'bank' => 'capitec', 'name' => 'Capitec savings'])->json('data.id');
    actAs($this->ws, $this->finance);
    bring($this->bank, "2026/12/10,-20000.00,TRANSFER TO SAVINGS\n");
    bring($savings, "2026/12/11,20000.00,TRANSFER FROM FNB\n");
    $out = lineId($this->bank, 'SAVINGS');
    expect(api('GET', "accounting/bank-lines/{$out}/suggestions")->json('data.0'))->toMatchArray(['type' => 'transfer', 'label' => 'Moved to Capitec savings', 'sure' => true]);

    $matched = api('POST', "accounting/bank-accounts/{$this->bank}/match-sure")->assertOk()->json('data.matched');
    expect($matched)->toBe(1);
    $in = $this->ws->within(fn () => BankLine::query()->where('bank_account_id', $savings)->first());
    expect($in->status)->toBe('matched')->and($in->match_type)->toBe('transfer');
    expect(($this->entryLines)($in->entry_id))->toBe([['1000', 0, 2000000], ['1010', 2000000, 0]]);

    api('POST', "accounting/bank-lines/{$out}/unmatch")->assertOk();
    expect($this->ws->within(fn () => BankLine::query()->where('status', 'new')->count()))->toBe(2);
});

it('“match the sure ones” leaves anything with two possible answers for a person', function (): void {
    $a = invoiceFor($this, 1000);
    $b = invoiceFor($this, 1000);
    bring($this->bank, "2026/12/20,1150.00,PAYMENT {$a['number']}\n2026/12/20,1150.00,EFT CREDIT\n2026/12/20,-25.00,SERVICE FEE\n");
    $lines = api('GET', "accounting/bank-accounts/{$this->bank}/lines?status=new");
    expect($lines->json('meta.sure'))->toBe(1);
    expect(api('POST', "accounting/bank-accounts/{$this->bank}/match-sure")->json('data.matched'))->toBe(1);
    expect(api('GET', 'accounting/bank-lines/'.lineId($this->bank, 'EFT CREDIT').'/suggestions')->json('data.0'))->toMatchArray(['ref' => $b['id'], 'sure' => false]);
});

it('refuses wrong matches: wrong direction, someone else’s line, a line already sorted', function (): void {
    $inv = invoiceFor($this, 1000);
    bring($this->bank, "2026/12/20,-1150.00,PAYMENT OUT\n");
    $line = lineId($this->bank, 'PAYMENT');
    api('POST', "accounting/bank-lines/{$line}/match", ['type' => 'invoice', 'ref' => $inv['id']])->assertUnprocessable();
    api('POST', "accounting/bank-lines/{$line}/match", ['type' => 'account', 'account_id' => ($this->acc)('1000')])->assertUnprocessable();
    api('POST', "accounting/bank-lines/{$line}/match", ['type' => 'account', 'account_id' => ($this->acc)('6900')])->assertOk();
    api('POST', "accounting/bank-lines/{$line}/match", ['type' => 'account', 'account_id' => ($this->acc)('6900')])->assertConflict();
    api('POST', 'accounting/bank-rules', ['company_id' => $this->ekasi, 'name' => 'Bank to bank', 'contains' => 'XFER', 'direction' => 'any', 'account_id' => ($this->acc)('1000')])->assertUnprocessable();

    $staff = $this->ws->addMember('company_member', 'Ekasi iT Solutions');
    actAs($this->ws, $staff);
    api('GET', "accounting/bank-lines/{$line}/suggestions")->assertForbidden();
    api('POST', "accounting/bank-lines/{$line}/unmatch")->assertForbidden();

    $other = Workspace::create('Other Group', ['Other Co']);
    $this->ws = $other;
    $this->origin = 'http://'.$other->host();
    actAs($other, $other->owner);
    api('GET', "accounting/bank-lines/{$line}/suggestions")->assertNotFound();
    api('POST', "accounting/bank-lines/{$line}/unmatch")->assertNotFound();
    expect($other->within(fn () => DB::table('acc_bank_rules')->count()))->toBe(0);
});
