<?php

declare(strict_types=1);

use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\Entry;
use App\Modules\Accounting\Models\Line;
use App\Modules\Accounting\Models\PostingIssue;
use App\Modules\Accounting\Services\AutoPosting;
use App\Modules\Purchasing\Events\SupplierInvoiceConfirmed;
use App\Modules\Purchasing\Models\Supplier;
use App\Modules\Purchasing\Models\SupplierInvoice;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Support\Workspace;

/*
 * Sprint 32C (ADR-0088): invoices, credit notes, payments and supplier
 * invoices post to the books by themselves, once, in the right accounts.
 */
beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    $this->travelTo('2026-12-24 10:00:00');
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->finance = $this->ws->addMember('finance', 'Ekasi iT Solutions');
    actAs($this->ws, $this->ws->owner);
    api('PUT', 'billing/settings', ['company_id' => $this->ekasi, 'vat_registered' => true, 'vat_number' => '4123456789', 'invoice_prefix' => 'EKA-INV',
        'credit_prefix' => 'EKA-CN', 'invoice_due_days' => 14])->assertOk();
    $this->client = api('POST', 'clients', ['name' => 'Orlando Clinic', 'home_company_id' => $this->ekasi])->assertCreated()->json('data');
    actAs($this->ws, $this->finance);
    $this->code = fn (string $id): string => (string) $this->ws->within(fn () => Account::query()->whereKey($id)->value('code'));
    $this->acc = fn (string $code): string => (string) $this->ws->within(fn () => Account::query()->where('company_id', $this->ekasi)->where('code', $code)->value('id'));
    $this->lines = fn (string $kind, ?string $sourceId = null): array => $this->ws->within(fn () => Line::query()
        ->whereIn('entry_id', Entry::query()->where('kind', $kind)->when($sourceId !== null, fn ($q) => $q->where('source_id', $sourceId))->pluck('id'))
        ->get()->map(fn (Line $l): array => [($this->code)($l->account_id), $l->debit_minor, $l->credit_minor])->sortBy(fn ($r) => $r[0].sprintf('%012d%012d', $r[1], $r[2]))->values()->all());
});

function setUpBooksFor(object $t): void
{
    api('POST', 'accounting/books', ['company_id' => $t->ekasi, 'industry' => 'services', 'year_end_month' => 2, 'starts_on' => '2026-03-01'])->assertCreated();
}

/** Issue an invoice for $rand rand before VAT, optionally for a saved item. */
function issueInvoice(object $t, int $rand, ?string $itemId = null): array
{
    $i = api('POST', 'billing/invoices', ['company_id' => $t->ekasi, 'client_id' => $t->client['id']])->assertCreated()->json('data');
    api('PUT', "billing/invoices/{$i['id']}", ['bill_to' => ['name' => 'Orlando Clinic', 'address' => '1 Mahalefele Road'],
        'lines' => [['kind' => 'item', 'description' => 'Access points', 'item_id' => $itemId, 'quantity_milli' => 1000, 'unit_price_minor' => $rand * 100]]])->assertOk();

    return api('POST', "billing/invoices/{$i['id']}/issue")->assertOk()->json('data');
}

it('posts an issued invoice once: debtors, sales and VAT', function (): void {
    setUpBooksFor($this);
    $inv = issueInvoice($this, 1000);
    expect(($this->lines)('invoice'))->toBe([['1100', 115000, 0], ['2200', 0, 15000], ['4000', 0, 100000]]);
    $entry = $this->ws->within(fn () => Entry::query()->where('kind', 'invoice')->first());
    expect($entry?->memo)->toBe('Invoice EKA-INV0001 · Orlando Clinic')->and($entry?->posted_by)->toBeNull();
    // Posting the same invoice again changes nothing.
    app(AutoPosting::class)->invoice($this->ekasi, $inv['id']);
    expect($this->ws->within(fn () => Entry::query()->where('kind', 'invoice')->count()))->toBe(1);
});

it('posts a credit note the other way round, and an item’s income where the owner said', function (): void {
    setUpBooksFor($this);
    $item = api('POST', 'billing/items', ['company_id' => $this->ekasi, 'name' => 'Wi-Fi installation', 'unit_price_minor' => 50000])->assertCreated()->json('data');
    api('PUT', 'accounting/mappings', ['company_id' => $this->ekasi, 'kind' => 'item', 'ref' => $item['id'], 'account_id' => ($this->acc)('6000')])->assertUnprocessable()
        ->assertJsonPath('title', 'That account doesn’t fit');
    api('PUT', 'accounting/mappings', ['company_id' => $this->ekasi, 'kind' => 'item', 'ref' => $item['id'], 'account_id' => ($this->acc)('4100')])->assertOk()
        ->assertJsonPath('data.items.0.account_id', ($this->acc)('4100'));
    $inv = issueInvoice($this, 1000, $item['id']);
    expect(($this->lines)('invoice'))->toBe([['1100', 115000, 0], ['2200', 0, 15000], ['4100', 0, 100000]]);

    $cn = api('POST', "billing/invoices/{$inv['id']}/credit")->assertCreated()->json('data');
    api('PUT', "billing/invoices/{$cn['id']}", ['credit_reason' => 'Returned', 'lines' => [['kind' => 'item', 'description' => 'Access points', 'quantity_milli' => 1000, 'unit_price_minor' => 40000]]]);
    api('POST', "billing/invoices/{$cn['id']}/issue")->assertOk();
    expect(($this->lines)('credit_note'))->toBe([['1100', 0, 46000], ['2200', 6000, 0], ['4000', 40000, 0]]);
});

it('posts payments to the bank (or where a method goes) and reverses a removed payment', function (): void {
    setUpBooksFor($this);
    $inv = issueInvoice($this, 1000);
    api('PUT', 'accounting/mappings', ['company_id' => $this->ekasi, 'kind' => 'payment_method', 'ref' => 'cash', 'account_id' => ($this->acc)('4000')])->assertUnprocessable();
    api('PUT', 'accounting/mappings', ['company_id' => $this->ekasi, 'kind' => 'payment_method', 'ref' => 'cash', 'account_id' => ($this->acc)('1050')])->assertOk();
    api('POST', "billing/invoices/{$inv['id']}/payments", ['amount_minor' => 50000, 'method' => 'eft', 'received_on' => '2026-12-20'])->assertCreated();
    $after = api('POST', "billing/invoices/{$inv['id']}/payments", ['amount_minor' => 20000, 'method' => 'cash', 'received_on' => '2026-12-21'])->assertCreated()->json('data');
    expect(($this->lines)('payment'))->toBe([['1000', 50000, 0], ['1050', 20000, 0], ['1100', 0, 20000], ['1100', 0, 50000]]);

    $cash = collect($after['payments'])->firstWhere('method', 'cash');
    api('DELETE', "billing/payments/{$cash['id']}")->assertNoContent();
    expect(($this->lines)('reversal', $cash['id']))->toBe([['1050', 0, 20000], ['1100', 20000, 0]]);
    $tb = api('GET', 'accounting/trial-balance?company_id='.$this->ekasi)->assertJsonPath('data.balanced', true)->json('data.rows');
    expect(collect($tb)->firstWhere('code', '1100')['debit_minor'])->toBe(65000);
});

it('posts a confirmed supplier invoice to costs, VAT paid and creditors, or the account set for the supplier', function (): void {
    setUpBooksFor($this);
    [$supplier, $si] = $this->ws->within(function (): array {
        $supplier = Supplier::query()->create(['name' => 'Rectron', 'company_ids' => [$this->ekasi]]);
        $si = SupplierInvoice::query()->create(['company_id' => $this->ekasi, 'reference' => 'SI-1', 'status' => SupplierInvoice::CONFIRMED, 'source' => 'upload',
            'supplier_id' => $supplier->id, 'supplier_name' => 'Rectron', 'invoice_number' => 'INV-77812', 'invoice_date' => '2026-12-10', 'vat_charged' => true,
            'subtotal_minor' => 100000, 'vat_minor' => 15000, 'total_minor' => 115000, 'read' => [], 'file_path' => 'x', 'file_name' => 'x.pdf', 'file_mime' => 'application/pdf', 'file_size' => 1]);

        return [$supplier, $si];
    });
    api('PUT', 'accounting/mappings', ['company_id' => $this->ekasi, 'kind' => 'supplier', 'ref' => $supplier->id, 'account_id' => ($this->acc)('1520')])->assertOk();
    asPerson($this->ws, $this->finance->id, fn () => event(new SupplierInvoiceConfirmed($this->ws->group->id, $this->ekasi, $si->id, $supplier->id, null, '2026-12-10', 100000, 15000, 115000)));
    expect(($this->lines)('supplier_invoice'))->toBe([['1200', 15000, 0], ['1520', 100000, 0], ['2000', 0, 115000]]);
    expect($this->ws->within(fn () => Entry::query()->where('kind', 'supplier_invoice')->value('memo')))->toBe('Supplier invoice INV-77812 · Rectron');
});

it('posts what happened before the books were set up, from the start date', function (): void {
    $this->travelTo('2026-02-20 10:00:00');
    issueInvoice($this, 300); // before the books start: left to opening balances
    $this->travelTo('2026-12-24 10:00:00');
    $inv = issueInvoice($this, 1000);
    api('POST', "billing/invoices/{$inv['id']}/payments", ['amount_minor' => 115000, 'method' => 'eft', 'received_on' => '2026-12-24'])->assertCreated();
    expect($this->ws->within(fn () => Entry::query()->count()))->toBe(0);

    api('POST', 'accounting/books', ['company_id' => $this->ekasi, 'industry' => 'services', 'year_end_month' => 2, 'starts_on' => '2026-03-01'])
        ->assertCreated()->assertJsonPath('data.posted', 2)->assertJsonPath('data.issues', 0);
    api('POST', 'accounting/catch-up', ['company_id' => $this->ekasi])->assertOk()->assertJsonPath('data.posted', 0);
});

it('posts into the first open day when the month is closed, saying so', function (): void {
    setUpBooksFor($this);
    api('POST', 'accounting/books/close', ['company_id' => $this->ekasi, 'through' => '2026-11-30'])->assertOk();
    $inv = api('POST', 'billing/invoices', ['company_id' => $this->ekasi, 'client_id' => $this->client['id']])->json('data');
    api('PUT', "billing/invoices/{$inv['id']}", ['issued_on' => '2026-11-28', 'bill_to' => ['name' => 'Orlando Clinic', 'address' => 'x'],
        'lines' => [['kind' => 'item', 'description' => 'Late one', 'quantity_milli' => 1000, 'unit_price_minor' => 10000]]])->assertOk();
    api('POST', "billing/invoices/{$inv['id']}/issue")->assertOk();
    $entry = $this->ws->within(fn () => Entry::query()->where('kind', 'invoice')->first());
    expect($entry?->date->toDateString())->toBe('2026-12-01')->and($entry?->memo)->toContain('dated 28 Nov 2026; posted on the first open day');
});

it('writes down what couldn’t post, never stopping the invoice, and posts it once fixed', function (): void {
    setUpBooksFor($this);
    $this->ws->within(fn () => Account::query()->where('company_id', $this->ekasi)->where('system_key', 'vat_output')->update(['system_key' => null]));
    $inv = issueInvoice($this, 1000);
    expect($inv['status'])->toBe('issued');
    api('GET', 'accounting/posting-issues?company_id='.$this->ekasi)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.label', 'Invoice EKA-INV0001');
    $this->ws->within(fn () => Account::query()->where('company_id', $this->ekasi)->where('code', '2200')->update(['system_key' => 'vat_output']));
    api('POST', 'accounting/catch-up', ['company_id' => $this->ekasi])->assertOk()->assertJsonPath('data.posted', 1)->assertJsonPath('data.issues', 0);
    expect($this->ws->within(fn () => PostingIssue::query()->whereNull('resolved_at')->count()))->toBe(0);
});

it('keeps where things land to people who manage the books, inside the company', function (): void {
    setUpBooksFor($this);
    actAs($this->ws, $this->ws->addMember('company_admin', 'Ekasi iT Solutions'));
    api('GET', 'accounting/mappings?company_id='.$this->ekasi)->assertOk()->assertJsonCount(13, 'data.methods');
    api('PUT', 'accounting/mappings', ['company_id' => $this->ekasi, 'kind' => 'payment_method', 'ref' => 'cash', 'account_id' => ($this->acc)('1050')])->assertForbidden();
    api('POST', 'accounting/catch-up', ['company_id' => $this->ekasi])->assertForbidden();
    actAs($this->ws, $this->finance);
    api('PUT', 'accounting/mappings', ['company_id' => $this->ekasi, 'kind' => 'payment_method', 'ref' => 'bitcoin', 'account_id' => ($this->acc)('1050')])->assertUnprocessable();
    api('PUT', 'accounting/mappings', ['company_id' => $this->ekasi, 'kind' => 'payment_method', 'ref' => 'cash', 'account_id' => (string) Str::uuid7()])->assertNotFound();
});
