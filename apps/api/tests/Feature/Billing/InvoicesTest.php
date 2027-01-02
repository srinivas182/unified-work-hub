<?php

declare(strict_types=1);

use App\Modules\Billing\Events\InvoiceIssued;
use App\Modules\Billing\Models\Invoice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->julo = $this->ws->companyId('Julocode');
    $this->admin = $this->ws->addMember('company_admin', 'Ekasi iT Solutions');
    $this->sipho = $this->ws->addMember('job_lead', 'Ekasi iT Solutions');
    $this->juloAdmin = $this->ws->addMember('company_admin', 'Julocode');
    actAs($this->ws, $this->admin);
    api('PUT', 'billing/settings', ['company_id' => $this->ekasi, 'vat_registered' => true, 'vat_number' => '4123456789', 'invoice_prefix' => 'EKA-INV',
        'credit_prefix' => 'EKA-CN', 'invoice_due_days' => 14, 'invoice_terms' => 'Payment within 14 days.', 'bank_details' => "FNB 62000000000\nBranch 250655"])->assertOk();
    $this->client = api('POST', 'clients', ['name' => 'Orlando Clinic', 'home_company_id' => $this->ekasi])->json('data');
    actAs($this->ws, $this->sipho);
});

/** A draft invoice with lines worth $rand rand before VAT. */
function draftInvoice(object $t, int $rand, ?string $address = '1 Mahalefele Road, Dube'): array
{
    $i = api('POST', 'billing/invoices', ['company_id' => $t->ekasi, 'client_id' => $t->client['id']])->assertCreated()->json('data');

    return api('PUT', "billing/invoices/{$i['id']}", ['bill_to' => ['name' => 'Orlando Clinic', 'address' => $address],
        'lines' => [['kind' => 'item', 'description' => 'Access points', 'quantity_milli' => 2000, 'unit_price_minor' => $rand * 50]]])->assertOk()->json('data');
}

it('turns an accepted quote into a draft invoice with the chosen lines, once', function (): void {
    $deal = api('POST', 'sales/deals', ['company_id' => $this->ekasi, 'title' => 'Wi-Fi', 'value_minor' => 100000, 'client_id' => $this->client['id']])->json('data');
    $q = api('POST', 'billing/quotes', ['company_id' => $this->ekasi, 'deal_id' => $deal['id']])->json('data');
    api('PUT', "billing/quotes/{$q['id']}", ['bill_to' => ['name' => 'Orlando Clinic', 'address' => '1 Mahalefele Road'], 'lines' => [
        ['kind' => 'item', 'description' => 'Access points', 'quantity_milli' => 1000, 'unit_price_minor' => 100000],
        ['kind' => 'item', 'description' => 'Support (optional, not chosen)', 'quantity_milli' => 1000, 'unit_price_minor' => 50000, 'optional' => true],
    ]]);
    api('POST', "billing/quotes/{$q['id']}/invoice")->assertStatus(409); // not accepted yet
    $url = api('POST', "billing/quotes/{$q['id']}/send", ['channel' => 'link'])->json('data.url');
    $this->withHeader('Origin', $this->origin)->postJson('http://'.$this->ws->host().'/api/v1/quote-links/'.substr($url, strrpos($url, '/q/') + 3).'/accept', ['name' => 'Thandi', 'agree' => true])->assertOk();

    $inv = api('POST', "billing/quotes/{$q['id']}/invoice")->assertCreated()->json('data');
    expect($inv)->toMatchArray(['kind' => 'invoice', 'status' => 'draft', 'number' => null, 'quote_number' => 'Q-0001', 'client_id' => $this->client['id'], 'deal_id' => $deal['id'], 'terms' => 'Payment within 14 days.'])
        ->and(array_column($inv['lines'], 'description'))->toBe(['Access points'])
        ->and($inv['totals']['total_minor'])->toBe(115000)
        ->and($inv['issued_on'])->toBe(now('Africa/Johannesburg')->toDateString())
        ->and($inv['due_on'])->toBe(now('Africa/Johannesburg')->addDays(14)->toDateString());
    expect(api('GET', "billing/quotes/{$q['id']}")->json('data.invoice_id'))->toBe($inv['id']);
    api('POST', "billing/quotes/{$q['id']}/invoice")->assertStatus(409);
});

it('gives numbers only when issuing, with no gaps, and locks issued invoices', function (): void {
    Event::fake([InvoiceIssued::class]);
    $a = draftInvoice($this, 1000);
    $b = draftInvoice($this, 2000);
    $thrownAway = draftInvoice($this, 300);
    api('DELETE', "billing/invoices/{$thrownAway['id']}")->assertNoContent();

    expect(api('POST', "billing/invoices/{$b['id']}/issue")->assertOk()->json('data'))->toMatchArray(['number' => 'EKA-INV0001', 'status' => 'issued']);
    expect(api('POST', "billing/invoices/{$a['id']}/issue")->json('data.number'))->toBe('EKA-INV0002');
    api('PUT', "billing/invoices/{$a['id']}", ['title' => 'Changed'])->assertStatus(409);
    api('DELETE', "billing/invoices/{$a['id']}")->assertStatus(409);
    api('POST', "billing/invoices/{$a['id']}/issue")->assertStatus(409);
    Event::assertDispatched(InvoiceIssued::class, fn (InvoiceIssued $e): bool => $e->number === 'EKA-INV0001' && $e->totalMinor === 230000 && $e->vatMinor === 30000);

    $pdf = api('GET', "billing/invoices/{$a['id']}/pdf")->assertOk();
    expect($pdf->headers->get('Content-Type'))->toBe('application/pdf')->and(str_starts_with((string) $pdf->getContent(), '%PDF'))->toBeTrue();

    // Julocode numbers from its own 1, with its default prefix.
    actAs($this->ws, $this->juloAdmin);
    $j = api('POST', 'billing/invoices', ['company_id' => $this->julo])->json('data');
    api('PUT', "billing/invoices/{$j['id']}", ['bill_to' => ['name' => 'Someone'], 'lines' => [['kind' => 'item', 'description' => 'App', 'quantity_milli' => 1000, 'unit_price_minor' => 100]]]);
    expect(api('POST', "billing/invoices/{$j['id']}/issue")->json('data.number'))->toBe('INV-0001');
});

it('asks for the client’s address on a tax invoice over R5 000', function (): void {
    $small = draftInvoice($this, 4000, null); // R4 600 incl. VAT
    api('POST', "billing/invoices/{$small['id']}/issue")->assertOk();
    $big = draftInvoice($this, 5000, null); // R5 750 incl. VAT
    expect($big['full_tax_invoice'])->toBeTrue();
    api('POST', "billing/invoices/{$big['id']}/issue")->assertStatus(422)->assertJsonPath('detail', fn (string $d): bool => str_contains($d, 'client’s address'));
    api('PUT', "billing/invoices/{$big['id']}", ['bill_to' => ['name' => 'Orlando Clinic', 'address' => '1 Mahalefele Road']]);
    api('POST', "billing/invoices/{$big['id']}/issue")->assertOk();
    $empty = api('POST', 'billing/invoices', ['company_id' => $this->ekasi])->json('data');
    api('POST', "billing/invoices/{$empty['id']}/issue")->assertStatus(422);
});

it('credits an issued invoice with a reason, never for more than is left', function (): void {
    $inv = draftInvoice($this, 2000);
    api('POST', "billing/invoices/{$inv['id']}/credit")->assertStatus(409); // still a draft
    $inv = api('POST', "billing/invoices/{$inv['id']}/issue")->json('data');

    $cn = api('POST', "billing/invoices/{$inv['id']}/credit")->assertCreated()->json('data');
    expect($cn)->toMatchArray(['kind' => 'credit_note', 'status' => 'draft', 'due_on' => null])
        ->and($cn['credited_invoice'])->toMatchArray(['number' => 'EKA-INV0001'])
        ->and($cn['totals']['total_minor'])->toBe(230000);
    api('POST', "billing/invoices/{$cn['id']}/issue")->assertStatus(422); // no reason yet
    api('PUT', "billing/invoices/{$cn['id']}", ['credit_reason' => 'One access point returned',
        'lines' => [['kind' => 'item', 'description' => 'Access points', 'quantity_milli' => 1000, 'unit_price_minor' => 100000]]]);
    expect(api('POST', "billing/invoices/{$cn['id']}/issue")->assertOk()->json('data.number'))->toBe('EKA-CN0001');

    $after = api('GET', "billing/invoices/{$inv['id']}")->json('data');
    expect($after)->toMatchArray(['credited_minor' => 115000, 'balance_minor' => 115000])->and($after['credit_notes'][0]['number'])->toBe('EKA-CN0001');

    $tooMuch = api('POST', "billing/invoices/{$inv['id']}/credit", ['reason' => 'All of it'])->json('data');
    api('POST', "billing/invoices/{$tooMuch['id']}/issue")->assertStatus(422)->assertJsonPath('detail', fn (string $d): bool => str_contains($d, 'R 1 150.00'));
});

it('sums output VAT for a period, takes credit notes off, and downloads a safe CSV', function (): void {
    $inv = api('POST', 'billing/invoices', ['company_id' => $this->ekasi])->json('data');
    api('PUT', "billing/invoices/{$inv['id']}", ['bill_to' => ['name' => '=HYPERLINK("x")', 'address' => 'A'], 'lines' => [
        ['kind' => 'item', 'description' => 'Laptops', 'quantity_milli' => 1000, 'unit_price_minor' => 1000000],
        ['kind' => 'item', 'description' => 'Export freight', 'quantity_milli' => 1000, 'unit_price_minor' => 50000, 'vat_code' => 'zero'],
    ]]);
    $inv = api('POST', "billing/invoices/{$inv['id']}/issue")->json('data');
    $cn = api('POST', "billing/invoices/{$inv['id']}/credit", ['reason' => 'Discount agreed'])->json('data');
    api('PUT', "billing/invoices/{$cn['id']}", ['lines' => [['kind' => 'item', 'description' => 'Discount on laptops', 'quantity_milli' => 1000, 'unit_price_minor' => 100000]]]);
    api('POST', "billing/invoices/{$cn['id']}/issue")->assertOk();
    draftInvoice($this, 9999); // drafts don't count

    $today = now('Africa/Johannesburg')->toDateString();
    $vat = api('GET', "billing/vat-summary?company_id={$this->ekasi}&from={$today}&to={$today}")->assertOk()->json('data');
    expect($vat['by_code'])->toBe([
        ['vat_code' => 'standard', 'net_minor' => 900000, 'vat_minor' => 135000],
        ['vat_code' => 'zero', 'net_minor' => 50000, 'vat_minor' => 0],
    ])->and($vat['totals'])->toBe(['net_minor' => 950000, 'vat_minor' => 135000, 'total_minor' => 1085000])
        ->and(array_column($vat['documents'], 'number'))->toBe(['EKA-CN0001', 'EKA-INV0001']);

    $csv = (string) api('GET', "billing/vat-summary?company_id={$this->ekasi}&from={$today}&to={$today}&format=csv")->assertOk()->getContent();
    expect($csv)->toContain('"\'=HYPERLINK(""x"")"')->toContain('"-1150.00"')->toContain('"Total"');
});

it('keeps invoices to their company and group', function (): void {
    $inv = draftInvoice($this, 1000);
    actAs($this->ws, $this->juloAdmin);
    api('GET', "billing/invoices/{$inv['id']}")->assertNotFound();
    api('POST', "billing/invoices/{$inv['id']}/issue")->assertNotFound();
    api('GET', "billing/invoices?company_id={$this->ekasi}")->assertForbidden();
    api('GET', "billing/vat-summary?company_id={$this->ekasi}")->assertForbidden();

    $other = Workspace::create();
    actAs($other, $other->owner);
    $o = 'http://'.$other->host();
    $this->withHeader('Origin', $o)->getJson($other->url("billing/invoices/{$inv['id']}"))->assertNotFound();
    $this->withHeader('Origin', $o)->postJson($other->url("billing/invoices/{$inv['id']}/credit"))->assertNotFound();
    $this->withHeader('Origin', $o)->getJson($other->url("billing/invoices/{$inv['id']}/pdf"))->assertNotFound();
});

it('numbers an invoice once when two people issue it at the same moment', function (): void {
    Event::fake([InvoiceIssued::class]);
    $a = draftInvoice($this, 1000);
    // The other person's request finishes just after this one has read the draft.
    $raced = false;
    Invoice::retrieved(function (Invoice $i) use (&$raced, $a): void {
        if (! $raced && $i->id === $a['id']) {
            $raced = true;
            DB::table('billing_invoices')->where('id', $a['id'])->update(['status' => 'issued', 'number' => 'EKA-INV0001']);
        }
    });
    api('POST', "billing/invoices/{$a['id']}/issue")->assertStatus(409)->assertJsonPath('title', 'Already issued');
    expect(api('GET', "billing/invoices/{$a['id']}")->json('data.number'))->toBe('EKA-INV0001');
    Event::assertNotDispatched(InvoiceIssued::class);
});
