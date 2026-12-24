<?php

declare(strict_types=1);

use App\Modules\Accounting\Models\Entry;
use App\Modules\Accounting\Models\Line;
use App\Modules\Accounting\Services\Vat201;
use App\Modules\Purchasing\Events\SupplierInvoiceConfirmed;
use App\Modules\Purchasing\Models\Supplier;
use App\Modules\Purchasing\Models\SupplierInvoice;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * Sprint 34B (ADR-0094): the VAT201 from the books.
 */
beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    $this->travelTo('2026-09-01 10:00:00');
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->finance = $this->ws->addMember('finance', 'Ekasi iT Solutions');
    actAs($this->ws, $this->ws->owner);
    api('PUT', 'billing/settings', ['company_id' => $this->ekasi, 'vat_registered' => true, 'vat_number' => '4123456789', 'invoice_prefix' => 'EKA-INV',
        'credit_prefix' => 'EKA-CN', 'invoice_due_days' => 30])->assertOk();
    $this->client = api('POST', 'clients', ['name' => 'Orlando Clinic', 'home_company_id' => $this->ekasi])->assertCreated()->json('data');
    api('POST', 'accounting/books', ['company_id' => $this->ekasi, 'industry' => 'services', 'year_end_month' => 2, 'starts_on' => '2026-03-01'])->assertCreated();
    actAs($this->ws, $this->finance);
    $this->acc = fn (string $code): string => (string) $this->ws->within(fn () => DB::table('acc_accounts')->where('company_id', $this->ekasi)->where('code', $code)->value('id'));
});

function vatInvoice(object $t, array $lines, string $on): array
{
    $t->travelTo($on.' 09:00:00');
    $i = api('POST', 'billing/invoices', ['company_id' => $t->ekasi, 'client_id' => $t->client['id']])->assertCreated()->json('data');
    api('PUT', "billing/invoices/{$i['id']}", ['bill_to' => ['name' => 'Orlando Clinic', 'address' => '1 Main Road'], 'lines' => $lines])->assertOk();

    return api('POST', "billing/invoices/{$i['id']}/issue")->assertOk()->json('data');
}

it('works out the VAT period for each SARS category', function (): void {
    expect(Vat201::period('A', '2026-10-15'))->toBe(['2026-10-01', '2026-11-30'])
        ->and(Vat201::period('A', '2026-11-30'))->toBe(['2026-10-01', '2026-11-30'])
        ->and(Vat201::period('B', '2026-10-15'))->toBe(['2026-09-01', '2026-10-31'])
        ->and(Vat201::period('B', '2027-01-05'))->toBe(['2027-01-01', '2027-02-28'])
        ->and(Vat201::period('A', '2027-01-05'))->toBe(['2026-12-01', '2027-01-31'])
        ->and(Vat201::period('C', '2026-10-15'))->toBe(['2026-10-01', '2026-10-31']);
});

it('fills the VAT201 from invoices and the books, checks it, and marks it submitted with a journal to VAT control', function (): void {
    api('GET', 'accounting/vat?company_id='.$this->ekasi)->assertOk()->assertJsonPath('data.category', null)->assertJsonPath('data.periods', []);
    api('PUT', 'accounting/vat/category', ['company_id' => $this->ekasi, 'category' => 'B'])->assertOk()->assertJsonPath('data.category', 'B');

    // September–October 2026: R 1 000 standard, R 500 zero-rated, R 200 exempt; a R 100 credit note.
    vatInvoice($this, [
        ['kind' => 'item', 'description' => 'Support', 'quantity_milli' => 1000, 'unit_price_minor' => 100000],
        ['kind' => 'item', 'description' => 'Export', 'quantity_milli' => 1000, 'unit_price_minor' => 50000, 'vat_code' => 'zero'],
        ['kind' => 'item', 'description' => 'Training', 'quantity_milli' => 1000, 'unit_price_minor' => 20000, 'vat_code' => 'exempt'],
    ], '2026-09-10');
    $second = vatInvoice($this, [['kind' => 'item', 'description' => 'Cabling', 'quantity_milli' => 1000, 'unit_price_minor' => 200000]], '2026-10-05');
    $cn = api('POST', "billing/invoices/{$second['id']}/credit")->assertCreated()->json('data');
    api('PUT', "billing/invoices/{$cn['id']}", ['credit_reason' => 'Discount agreed', 'lines' => [['kind' => 'item', 'description' => 'Discount', 'quantity_milli' => 1000, 'unit_price_minor' => 10000]]])->assertOk();
    api('POST', "billing/invoices/{$cn['id']}/issue")->assertOk();

    // Input: a supplier invoice for a laptop (fixed asset) and another for stationery; a bank fee with VAT.
    [$laptop, $paper] = $this->ws->within(function (): array {
        $s = Supplier::query()->create(['name' => 'Rectron', 'company_ids' => [$this->ekasi]]);
        $mk = fn (string $n, int $net) => SupplierInvoice::query()->create(['company_id' => $this->ekasi, 'reference' => 'SI-'.$n, 'status' => SupplierInvoice::CONFIRMED, 'source' => 'upload',
            'supplier_id' => $s->id, 'supplier_name' => 'Rectron', 'invoice_number' => $n, 'invoice_date' => '2026-10-02', 'vat_charged' => true,
            'subtotal_minor' => $net, 'vat_minor' => intdiv($net * 15, 100), 'total_minor' => $net + intdiv($net * 15, 100), 'read' => [], 'file_path' => 'x', 'file_name' => 'x.pdf', 'file_mime' => 'application/pdf', 'file_size' => 1]);

        return [$mk('LAP-1', 1000000), $mk('PAP-1', 40000)];
    });
    actAs($this->ws, $this->ws->owner);
    api('PUT', 'accounting/mappings', ['company_id' => $this->ekasi, 'kind' => 'supplier', 'ref' => $laptop->supplier_id, 'account_id' => ($this->acc)('1520')])->assertOk();
    actAs($this->ws, $this->finance);
    asPerson($this->ws, $this->finance->id, fn () => event(new SupplierInvoiceConfirmed($this->ws->group->id, $this->ekasi, $laptop->id, $laptop->supplier_id, null, '2026-10-02', 1000000, 150000, 1150000)));
    $this->ws->within(fn () => DB::table('acc_mappings')->where('kind', 'supplier')->delete());
    asPerson($this->ws, $this->finance->id, fn () => event(new SupplierInvoiceConfirmed($this->ws->group->id, $this->ekasi, $paper->id, $paper->supplier_id, null, '2026-10-02', 40000, 6000, 46000)));

    $this->travelTo('2026-11-03 09:00:00');
    $r = api('GET', 'accounting/vat/2026-10-31?company_id='.$this->ekasi)->assertOk()->json('data');
    expect($r['label'])->toBe('September – October 2026')
        ->and($r['fields'])->toMatchArray(['f1' => 115000 + 230000 - 11500, 'f2' => 50000, 'f3' => 20000, 'f4' => 15000 + 30000 - 1500, 'f13' => 43500,
            'f14' => 150000, 'f15' => 6000, 'f19' => 156000, 'f20' => 43500 - 156000]);
    expect(collect($r['checks'])->every(fn ($c) => $c['ok']))->toBeTrue();
    expect(collect($r['documents']['input'])->firstWhere('capital', true)['vat_minor'])->toBe(150000);

    $csv = $this->get($this->ws->url('accounting/vat/2026-10-31?company_id='.$this->ekasi.'&format=csv'), ['Origin' => $this->origin])->assertOk()->getContent();
    expect($csv)->toContain('"4 Output tax on field 1","435.00"')->toContain('"20 VAT payable (refundable if negative)","-1125.00"');

    api('POST', 'accounting/vat/2026-12-31/submit', ['company_id' => $this->ekasi])->assertUnprocessable(); // not over yet
    api('POST', 'accounting/vat/2026-10-31/submit', ['company_id' => $this->ekasi, 'reference' => 'eFiling 123'])->assertCreated()->assertJsonPath('data.submitted.reference', 'eFiling 123');
    api('POST', 'accounting/vat/2026-10-31/submit', ['company_id' => $this->ekasi])->assertConflict();
    $entry = $this->ws->within(fn () => Entry::query()->where('kind', 'vat_return')->first());
    $lines = $this->ws->within(fn () => Line::query()->where('entry_id', $entry->id)->get()->mapWithKeys(fn ($l) => [DB::table('acc_accounts')->where('id', $l->account_id)->value('code') => $l->debit_minor - $l->credit_minor])->all());
    expect($lines)->toBe(['2200' => 43500, '1200' => -156000, '2250' => 112500]);
    expect(api('GET', 'accounting/vat?company_id='.$this->ekasi)->json('data.periods'))->toContain(['from' => '2026-09-01', 'to' => '2026-10-31', 'label' => 'September – October 2026', 'submitted' => true, 'due' => '2026-11-30', 'payable_minor' => -112500]);
    // The submitted fields stay as they were, and the category can't quietly change.
    api('PUT', 'accounting/vat/category', ['company_id' => $this->ekasi, 'category' => 'A'])->assertConflict();

    api('POST', 'accounting/vat/2026-10-31/undo', ['company_id' => $this->ekasi, 'reason' => 'Correction needed'])->assertForbidden();
    actAs($this->ws, $this->ws->owner);
    api('POST', 'accounting/vat/2026-10-31/undo', ['company_id' => $this->ekasi, 'reason' => 'Correction needed'])->assertOk()->assertJsonPath('data.submitted', null);
    expect($this->ws->within(fn () => Entry::query()->where('kind', 'reversal')->count()))->toBe(1);
});

it('counts money in with VAT at the bank as a supply, and shows when invoices and the books disagree', function (): void {
    api('PUT', 'accounting/vat/category', ['company_id' => $this->ekasi, 'category' => 'C'])->assertOk();
    actAs($this->ws, $this->ws->owner);
    $bank = api('POST', 'accounting/bank-accounts', ['company_id' => $this->ekasi, 'bank' => 'fnb', 'name' => 'FNB'])->json('data.id');
    actAs($this->ws, $this->finance);
    $this->post($this->ws->url("accounting/bank-accounts/{$bank}/import"), ['file' => UploadedFile::fake()->createWithContent('s.csv', "Date,Amount,Description\n2026/09/12,1150.00,CASH SALE\n")],
        ['Origin' => $this->origin, 'Accept' => 'application/json'])->assertCreated();
    $line = (string) api('GET', "accounting/bank-accounts/{$bank}/lines")->json('data.0.id');
    api('POST', "accounting/bank-lines/{$line}/match", ['type' => 'account', 'account_id' => ($this->acc)('4000'), 'vat' => true])->assertOk();
    // A journal straight to VAT output, with the output code, that no invoice explains.
    api('POST', 'accounting/journals', ['company_id' => $this->ekasi, 'date' => '2026-09-20', 'memo' => 'VAT correction',
        'lines' => [['account_id' => ($this->acc)('6900'), 'debit_minor' => 1000], ['account_id' => ($this->acc)('2200'), 'credit_minor' => 1000, 'vat_code' => 'output']]])->assertCreated();

    $this->travelTo('2026-10-02 09:00:00');
    $r = api('GET', 'accounting/vat/2026-09-30?company_id='.$this->ekasi)->json('data');
    expect($r['label'])->toBe('September 2026')->and($r['fields']['f4'])->toBe(15000 + 1000)->and($r['fields']['f1'])->toBeGreaterThanOrEqual(115000);
    expect($r['checks'][1]['ok'])->toBeTrue(); // bank VAT and journal VAT both count as "not from an invoice"
});

it('keeps VAT returns to people who can see the books', function (): void {
    $staff = $this->ws->addMember('company_member', 'Ekasi iT Solutions');
    actAs($this->ws, $staff);
    api('GET', 'accounting/vat?company_id='.$this->ekasi)->assertForbidden();
    api('PUT', 'accounting/vat/category', ['company_id' => $this->ekasi, 'category' => 'B'])->assertForbidden();
    $other = Workspace::create('Other Group', ['Other Co']);
    $this->ws = $other;
    $this->origin = 'http://'.$other->host();
    actAs($other, $other->owner);
    api('GET', 'accounting/vat/2026-10-31?company_id='.$this->ekasi)->assertForbidden();
    expect($other->within(fn () => DB::table('acc_vat_returns')->count()))->toBe(0);
});
