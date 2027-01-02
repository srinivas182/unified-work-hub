<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/* Batch C (ADR-0171): a deposit from an accepted quote, taken off the final invoice. */

beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->admin = $this->ws->addMember('company_admin', 'Ekasi iT Solutions');
    $this->juloAdmin = $this->ws->addMember('company_admin', 'Julocode');
    actAs($this->ws, $this->ws->owner);
    api('PUT', 'billing/settings', ['company_id' => $this->ekasi, 'vat_registered' => true, 'vat_number' => '4123456789', 'invoice_prefix' => 'INV-'])->assertOk();
    api('POST', 'accounting/books', ['company_id' => $this->ekasi, 'industry' => 'services', 'year_end_month' => 2, 'starts_on' => '2026-03-01'])->assertCreated();
    actAs($this->ws, $this->admin);
    $this->client = api('POST', 'clients', ['name' => 'Orlando Clinic', 'home_company_id' => $this->ekasi])->json('data');
    // R 10 000 of work with VAT (R 11 500) and R 1 000 of zero-rated export freight.
    $q = api('POST', 'billing/quotes', ['company_id' => $this->ekasi, 'client_id' => $this->client['id']])->json('data');
    api('PUT', "billing/quotes/{$q['id']}", ['title' => 'Clinic Wi-Fi', 'bill_to' => ['name' => 'Orlando Clinic', 'address' => '1 Mahalefele Road'], 'lines' => [
        ['kind' => 'item', 'description' => 'Access points and install', 'quantity_milli' => 1000, 'unit_price_minor' => 1000000],
        ['kind' => 'item', 'description' => 'Export freight', 'quantity_milli' => 1000, 'unit_price_minor' => 100000, 'vat_code' => 'zero'],
    ]])->assertOk();
    $this->quote = $q;
});

function acceptQuote(object $t): void
{
    $url = api('POST', "billing/quotes/{$t->quote['id']}/send", ['channel' => 'link'])->json('data.url');
    $t->withHeader('Origin', $t->origin)->postJson('http://'.$t->ws->host().'/api/v1/quote-links/'.substr($url, strrpos($url, '/q/') + 3).'/accept', ['name' => 'Thandi', 'agree' => true])->assertOk();
}

it('asks for a deposit with VAT on it, then takes it off the final invoice so VAT and the books add up', function (): void {
    api('POST', "billing/quotes/{$this->quote['id']}/deposit", ['percent' => 50])->assertStatus(409); // not accepted yet
    acceptQuote($this);

    $deposit = api('POST', "billing/quotes/{$this->quote['id']}/deposit", ['percent' => 50])->assertCreated()->json('data');
    // Half of R 12 500, split as the quote is: R 5 750 with VAT and R 500 zero-rated.
    expect($deposit)->toMatchArray(['is_deposit' => true, 'status' => 'draft', 'quote_id' => $this->quote['id'], 'prices_include_vat' => true])
        ->and($deposit['totals'])->toMatchArray(['total_minor' => 625000, 'vat_minor' => 75000, 'subtotal_minor' => 550000])
        ->and(array_column($deposit['lines'], 'description'))->toBe(['Deposit (50%) for quote Q-0001: Clinic Wi-Fi (items with VAT)', 'Deposit (50%) for quote Q-0001: Clinic Wi-Fi (zero-rated items)']);

    // The final invoice waits for the deposit to be issued; a second deposit can't go past the quote.
    api('POST', "billing/quotes/{$this->quote['id']}/invoice")->assertStatus(409)->assertJsonPath('title', 'Finish the deposit first');
    api('POST', "billing/quotes/{$this->quote['id']}/deposit", ['amount_minor' => 700000])->assertStatus(422)->assertJsonPath('detail', fn (string $d): bool => str_contains($d, 'R 6 250.00'));
    api('POST', "billing/invoices/{$deposit['id']}/issue")->assertOk()->assertJsonPath('data.number', 'INV-0001');
    api('POST', "billing/invoices/{$deposit['id']}/payments", ['amount_minor' => 625000, 'method' => 'eft', 'received_on' => now('Africa/Johannesburg')->toDateString()])->assertCreated();
    expect(api('GET', "billing/quotes/{$this->quote['id']}")->json('data'))->toMatchArray(['left_to_invoice_minor' => 625000])
        ->and(api('GET', "billing/quotes/{$this->quote['id']}")->json('data.deposits.0'))->toMatchArray(['number' => 'INV-0001', 'paid_minor' => 625000]);

    $final = api('POST', "billing/quotes/{$this->quote['id']}/invoice")->assertCreated()->json('data');
    $less = array_values(array_filter($final['lines'], fn (array $l): bool => $l['deposit_invoice_id'] !== null));
    expect(array_column($less, 'description'))->toBe(['Less deposit paid (INV-0001) (items with VAT)', 'Less deposit paid (INV-0001) (zero-rated items)'])
        ->and($less[0])->toMatchArray(['net_minor' => -500000, 'vat_minor' => -75000, 'total_minor' => -575000, 'vat_code' => 'standard'])
        ->and($final['totals'])->toMatchArray(['total_minor' => 625000, 'vat_minor' => 75000, 'subtotal_minor' => 550000]);

    // Saving the draft (the web leaves the deposit lines out) keeps them; they can't be typed over.
    $saved = api('PUT', "billing/invoices/{$final['id']}", ['notes' => 'Thanks', 'lines' => [
        ['kind' => 'item', 'description' => 'Access points and install', 'quantity_milli' => 1000, 'unit_price_minor' => 1000000],
        ['kind' => 'item', 'description' => 'Export freight', 'quantity_milli' => 1000, 'unit_price_minor' => 100000, 'vat_code' => 'zero'],
    ]])->assertOk()->json('data');
    expect($saved['totals']['total_minor'])->toBe(625000)->and(count($saved['lines']))->toBe(4);
    api('POST', "billing/invoices/{$final['id']}/issue")->assertOk();

    // A deposit already taken off can't be credited, and no new deposit can be added.
    api('POST', "billing/invoices/{$deposit['id']}/credit")->assertStatus(409);
    api('POST', "billing/quotes/{$this->quote['id']}/deposit", ['percent' => 10])->assertStatus(409);

    // Output VAT over both invoices is the quote's VAT; sales are the quote's before-VAT amount.
    $today = now('Africa/Johannesburg')->toDateString();
    $vat = api('GET', "billing/vat-summary?company_id={$this->ekasi}&from={$today}&to={$today}")->json('data');
    expect($vat['totals'])->toBe(['net_minor' => 1100000, 'vat_minor' => 150000, 'total_minor' => 1250000])
        ->and($vat['by_code'])->toBe([['vat_code' => 'standard', 'net_minor' => 1000000, 'vat_minor' => 150000], ['vat_code' => 'zero', 'net_minor' => 100000, 'vat_minor' => 0]]);

    // The books: what the client owes is nil (deposit paid, final open for the rest), VAT output is R 1 500.
    $balance = fn (string $code): int => (int) $this->ws->within(fn () => DB::table('acc_lines')->join('acc_accounts', 'acc_accounts.id', '=', 'acc_lines.account_id')
        ->where('acc_lines.company_id', $this->ekasi)->where('acc_accounts.code', $code)->selectRaw('coalesce(sum(debit_minor - credit_minor), 0) as b')->value('b'));
    $debtors = (string) $this->ws->within(fn () => DB::table('acc_accounts')->where('company_id', $this->ekasi)->where('system_key', 'debtors')->value('code'));
    $output = (string) $this->ws->within(fn () => DB::table('acc_accounts')->where('company_id', $this->ekasi)->where('system_key', 'vat_output')->value('code'));
    expect($balance($debtors))->toBe(625000)->and($balance($output))->toBe(-150000);
});

it('takes an unpaid deposit off too, and says it isn’t paid yet; refuses deposits over the quote', function (): void {
    acceptQuote($this);
    api('POST', "billing/quotes/{$this->quote['id']}/deposit", ['amount_minor' => 0])->assertStatus(422);
    api('POST', "billing/quotes/{$this->quote['id']}/deposit", ['percent' => 30, 'amount_minor' => 100])->assertStatus(422);
    $d = api('POST', "billing/quotes/{$this->quote['id']}/deposit", ['amount_minor' => 115000])->assertCreated()->json('data');
    expect($d['totals']['total_minor'])->toBe(115000);
    api('POST', "billing/invoices/{$d['id']}/issue")->assertOk();
    $final = api('POST', "billing/quotes/{$this->quote['id']}/invoice")->assertCreated()->json('data');
    expect(collect($final['lines'])->pluck('description')->filter(fn (string $x): bool => str_starts_with($x, 'Less'))->values()->all())
        ->each->toContain('not paid yet')
        ->and($final['totals']['total_minor'])->toBe(1250000 - 115000);
});

it('keeps deposits to their company and group', function (): void {
    acceptQuote($this);
    actAs($this->ws, $this->juloAdmin);
    api('POST', "billing/quotes/{$this->quote['id']}/deposit", ['percent' => 50])->assertNotFound();
    $other = Workspace::create('Other Group');
    actAs($other, $other->owner);
    $this->withHeader('Origin', 'http://'.$other->host())->postJson($other->url("billing/quotes/{$this->quote['id']}/deposit"), ['percent' => 50])->assertNotFound();
});
