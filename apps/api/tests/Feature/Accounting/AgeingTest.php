<?php

declare(strict_types=1);

use App\Modules\Billing\Models\Invoice;
use App\Modules\Purchasing\Events\SupplierInvoiceConfirmed;
use App\Modules\Purchasing\Models\Supplier;
use App\Modules\Purchasing\Models\SupplierInvoice;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * Sprint 34A (ADR-0093): customers and suppliers, ageing, and accounts that agree with the books.
 */
beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    $this->travelTo('2026-10-01 10:00:00');
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->finance = $this->ws->addMember('finance', 'Ekasi iT Solutions');
    actAs($this->ws, $this->ws->owner);
    api('PUT', 'billing/settings', ['company_id' => $this->ekasi, 'vat_registered' => true, 'vat_number' => '4123456789', 'invoice_prefix' => 'EKA-INV',
        'credit_prefix' => 'EKA-CN', 'invoice_due_days' => 30])->assertOk();
    $this->orlando = api('POST', 'clients', ['name' => 'Orlando Clinic', 'home_company_id' => $this->ekasi])->assertCreated()->json('data');
    $this->acme = api('POST', 'clients', ['name' => 'Acme Construction', 'home_company_id' => $this->ekasi])->assertCreated()->json('data');
    api('POST', 'accounting/books', ['company_id' => $this->ekasi, 'industry' => 'services', 'year_end_month' => 2, 'starts_on' => '2026-03-01'])->assertCreated();
    actAs($this->ws, $this->finance);
    $this->acc = fn (string $code): string => (string) $this->ws->within(fn () => DB::table('acc_accounts')->where('company_id', $this->ekasi)->where('code', $code)->value('id'));
});

function issueFor(object $t, array $client, int $rand, string $on): array
{
    $t->travelTo($on.' 09:00:00');
    $i = api('POST', 'billing/invoices', ['company_id' => $t->ekasi, 'client_id' => $client['id']])->assertCreated()->json('data');
    api('PUT', "billing/invoices/{$i['id']}", ['bill_to' => ['name' => $client['name'], 'address' => '1 Main Road'],
        'lines' => [['kind' => 'item', 'description' => 'Work', 'quantity_milli' => 1000, 'unit_price_minor' => $rand * 100]]])->assertOk();

    return api('POST', "billing/invoices/{$i['id']}/issue")->assertOk()->json('data');
}

it('ages what customers owe by due date or invoice date, and agrees with Debtors in the books', function (): void {
    $old = issueFor($this, $this->orlando, 1000, '2026-07-01');   // R 1 150, due 31 Jul
    $mid = issueFor($this, $this->orlando, 2000, '2026-09-10');   // R 2 300, due 10 Oct
    $acme = issueFor($this, $this->acme, 4000, '2026-08-15');     // R 4 600, due 14 Sep
    $this->travelTo('2026-10-20 09:00:00');
    api('POST', "billing/invoices/{$acme['id']}/payments", ['amount_minor' => 100000, 'method' => 'eft', 'received_on' => '2026-10-05'])->assertCreated();

    $r = api('GET', 'accounting/ageing/debtors?company_id='.$this->ekasi.'&as_at=2026-10-20')->assertOk()->json('data');
    expect($r['total_minor'])->toBe(115000 + 230000 + 360000)
        ->and($r['buckets'])->toBe(['current' => 0, 'days_1_30' => 230000, 'days_31_60' => 360000, 'days_61_90' => 115000, 'days_90_plus' => 0])
        ->and($r['ledger_minor'])->toBe($r['total_minor'])->and($r['difference_minor'])->toBe(0)->and($r['other_postings'])->toBe([]);
    expect($r['rows'][0]['name'])->toBe('Orlando Clinic')->and($r['rows'][0]['oldest_days'])->toBe(81);
    expect(collect($r['rows'][0]['items'])->firstWhere('id', $old['id']))->toMatchArray(['bucket' => 'days_61_90', 'link' => '/invoices/'.$old['id']]);

    // By invoice date: 40, 66 and 111 days. On 30 Sep nothing had been paid.
    $byInvoice = api('GET', 'accounting/ageing/debtors?company_id='.$this->ekasi.'&as_at=2026-10-20&basis=invoice')->json('data');
    expect($byInvoice['buckets'])->toBe(['current' => 0, 'days_1_30' => 0, 'days_31_60' => 230000, 'days_61_90' => 360000, 'days_90_plus' => 115000]);
    $sep = api('GET', 'accounting/ageing/debtors?company_id='.$this->ekasi.'&as_at=2026-09-30')->json('data');
    expect($sep['total_minor'])->toBe(115000 + 230000 + 460000)->and($sep['difference_minor'])->toBe(0);

    // A journal straight to Debtors shows as its own line, so the two still reconcile in plain sight.
    api('POST', 'accounting/journals', ['company_id' => $this->ekasi, 'date' => '2026-10-15', 'memo' => 'Write-off rounding',
        'lines' => [['account_id' => ($this->acc)('6900'), 'debit_minor' => 500], ['account_id' => ($this->acc)('1100'), 'credit_minor' => 500]]])->assertCreated();
    $j = api('GET', 'accounting/ageing/debtors?company_id='.$this->ekasi.'&as_at=2026-10-20')->json('data');
    expect($j['other_postings'])->toBe([['kind' => 'manual', 'label' => 'Journals posted straight to Debtors', 'amount_minor' => -500]])->and($j['difference_minor'])->toBe(0);

    $csv = $this->get($this->ws->url('accounting/ageing/debtors?company_id='.$this->ekasi.'&as_at=2026-10-20&format=csv'), ['Origin' => $this->origin])->assertOk();
    expect($csv->headers->get('Content-Type'))->toContain('text/csv')->and($csv->getContent())->toContain('"Orlando Clinic","0.00","2300.00","0.00","1150.00","0.00","3450.00"');
});

it('shows a customer’s account from the ledger with a running balance', function (): void {
    issueFor($this, $this->orlando, 1000, '2026-07-01');
    $inv = issueFor($this, $this->orlando, 2000, '2026-09-10');
    $this->travelTo('2026-10-20 09:00:00');
    api('POST', "billing/invoices/{$inv['id']}/payments", ['amount_minor' => 230000, 'method' => 'eft', 'received_on' => '2026-10-05'])->assertCreated();

    $a = api('GET', "accounting/ageing/debtors/{$this->orlando['id']}?company_id={$this->ekasi}&from=2026-08-01&to=2026-10-31")->assertOk()->json('data');
    expect($a['opening_minor'])->toBe(115000)->and($a['closing_minor'])->toBe(115000)->and($a['lines'])->toHaveCount(2)
        ->and($a['lines'][0])->toMatchArray(['kind' => 'invoice', 'debit_minor' => 230000, 'balance_minor' => 345000])
        ->and($a['lines'][1])->toMatchArray(['kind' => 'payment', 'credit_minor' => 230000, 'balance_minor' => 115000]);
    api('GET', "accounting/ageing/debtors/{$this->orlando['id']}?company_id={$this->ekasi}&from=2026-10-31&to=2026-08-01")->assertUnprocessable();
});

it('carries invoices from before the books started in the opening balance, and says when it doesn’t agree', function (): void {
    actAs($this->ws, $this->ws->owner);
    actAs($this->ws, $this->finance);
    $this->ws->within(fn () => DB::table('acc_books')->where('company_id', $this->ekasi)->update(['starts_on' => '2026-08-01']));
    issueFor($this, $this->orlando, 1000, '2026-07-01'); // before the books: not posted
    $this->travelTo('2026-10-20 09:00:00');
    $r = api('GET', 'accounting/ageing/debtors?company_id='.$this->ekasi.'&as_at=2026-10-20')->json('data');
    expect($r['other_postings'][0])->toMatchArray(['kind' => 'opening', 'amount_minor' => -115000])->and($r['difference_minor'])->toBe(0);

    api('PUT', 'accounting/opening-balances', ['company_id' => $this->ekasi, 'balances' => [['account_id' => ($this->acc)('1100'), 'amount_minor' => 115000], ['account_id' => ($this->acc)('3900'), 'amount_minor' => -115000]]])->assertOk();
    $r = api('GET', 'accounting/ageing/debtors?company_id='.$this->ekasi.'&as_at=2026-10-20')->json('data');
    expect($r['other_postings'])->toBe([])->and($r['difference_minor'])->toBe(0)->and($r['total_minor'])->toBe(115000);
});

it('ages what we owe suppliers, less what the bank paid, and agrees with Creditors', function (): void {
    $this->travelTo('2026-10-20 09:00:00');
    [$rectron, $makro] = $this->ws->within(function (): array {
        $r = Supplier::query()->create(['name' => 'Rectron', 'company_ids' => [$this->ekasi]]);
        $m = Supplier::query()->create(['name' => 'Makro', 'company_ids' => [$this->ekasi]]);

        return [$r, $m];
    });
    $si = function (Supplier $s, string $number, string $date, ?string $due, int $total) {
        $inv = $this->ws->within(fn () => SupplierInvoice::query()->create(['company_id' => $this->ekasi, 'reference' => 'SI-'.$number, 'status' => SupplierInvoice::CONFIRMED, 'source' => 'upload',
            'supplier_id' => $s->id, 'supplier_name' => $s->name, 'invoice_number' => $number, 'invoice_date' => $date, 'due_date' => $due, 'vat_charged' => true,
            'subtotal_minor' => intdiv($total * 100, 115), 'vat_minor' => $total - intdiv($total * 100, 115), 'total_minor' => $total, 'read' => [], 'file_path' => 'x', 'file_name' => 'x.pdf', 'file_mime' => 'application/pdf', 'file_size' => 1]));
        asPerson($this->ws, $this->finance->id, fn () => event(new SupplierInvoiceConfirmed($this->ws->group->id, $this->ekasi, $inv->id, $s->id, null, $date, $inv->subtotal_minor, $inv->vat_minor, $total)));

        return $inv;
    };
    $a = $si($rectron, 'R-1', '2026-08-01', '2026-08-31', 115000);
    $si($rectron, 'R-2', '2026-10-01', null, 230000);
    $si($makro, 'M-9', '2026-09-15', '2026-09-30', 46000);
    actAs($this->ws, $this->ws->owner);
    $bank = api('POST', 'accounting/bank-accounts', ['company_id' => $this->ekasi, 'bank' => 'fnb', 'name' => 'FNB'])->json('data.id');
    actAs($this->ws, $this->finance);
    $this->post($this->ws->url("accounting/bank-accounts/{$bank}/import"), ['file' => UploadedFile::fake()->createWithContent('s.csv', "Date,Amount,Description\n2026/10/10,-500.00,PAYMENT RECTRON R-1\n")],
        ['Origin' => $this->origin, 'Accept' => 'application/json'])->assertCreated();
    $line = (string) api('GET', "accounting/bank-accounts/{$bank}/lines")->json('data.0.id');
    api('POST', "accounting/bank-lines/{$line}/match", ['type' => 'supplier_invoice', 'ref' => $a->id])->assertOk();

    $r = api('GET', 'accounting/ageing/creditors?company_id='.$this->ekasi.'&as_at=2026-10-20')->assertOk()->json('data');
    expect($r['total_minor'])->toBe(65000 + 230000 + 46000)
        ->and($r['buckets'])->toBe(['current' => 230000, 'days_1_30' => 46000, 'days_31_60' => 65000, 'days_61_90' => 0, 'days_90_plus' => 0])
        ->and($r['ledger_minor'])->toBe($r['total_minor'])->and($r['difference_minor'])->toBe(0);
    $acc = api('GET', "accounting/ageing/creditors/{$rectron->id}?company_id={$this->ekasi}&from=2026-08-01&to=2026-10-31")->json('data');
    expect($acc['closing_minor'])->toBe(295000)->and(array_column($acc['lines'], 'kind'))->toBe(['supplier_invoice', 'supplier_invoice', 'supplier_payment']);
});

it('keeps ageing to people who can see the books', function (): void {
    $staff = $this->ws->addMember('company_member', 'Ekasi iT Solutions');
    actAs($this->ws, $staff);
    api('GET', 'accounting/ageing/debtors?company_id='.$this->ekasi)->assertForbidden();
    api('GET', "accounting/ageing/debtors/{$this->orlando['id']}?company_id={$this->ekasi}")->assertForbidden();
    $jul = $this->ws->addMember('finance', 'Julocode');
    actAs($this->ws, $jul);
    api('GET', 'accounting/ageing/creditors?company_id='.$this->ekasi)->assertForbidden();
    $other = Workspace::create('Other Group', ['Other Co']);
    $this->ws = $other;
    $this->origin = 'http://'.$other->host();
    actAs($other, $other->owner);
    api('GET', 'accounting/ageing/debtors?company_id='.$this->ekasi)->assertForbidden();
    expect($other->within(fn () => Invoice::query()->count()))->toBe(0);
});
