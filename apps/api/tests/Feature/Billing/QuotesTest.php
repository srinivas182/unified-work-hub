<?php

declare(strict_types=1);

use App\Support\Ai\LanguageModel;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

beforeEach(function (): void {
    Notification::fake();
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->julo = $this->ws->companyId('Julocode');
    $this->admin = $this->ws->addMember('company_admin', 'Ekasi iT Solutions');
    $this->sipho = $this->ws->addMember('job_lead', 'Ekasi iT Solutions');
    $this->staff = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->juloAdmin = $this->ws->addMember('company_admin', 'Julocode');
});

function vatRegistered(object $test): void
{
    actAs($test->ws, $test->admin);
    api('PUT', 'billing/settings', ['company_id' => $test->ekasi, 'legal_name' => 'Ekasi iT Solutions (Pty) Ltd', 'vat_registered' => true, 'vat_number' => '4123456789',
        'address' => "12 Vilakazi Street\nOrlando West, Soweto", 'quote_prefix' => 'EKA-Q', 'quote_valid_days' => 14, 'quote_terms' => '50% deposit before work starts.'])->assertOk();
}

function aiAnswers(string $json): void
{
    app()->instance(LanguageModel::class, new class($json) implements LanguageModel
    {
        public function __construct(private string $json) {}

        public function available(): bool
        {
            return true;
        }

        public function complete(string $system, array $messages, int $maxTokens = 4000): string
        {
            return $this->json;
        }
    });
}

it('starts with the company’s name, no VAT until it’s registered, and checks the VAT number', function (): void {
    actAs($this->ws, $this->admin);
    expect(api('GET', "billing/settings?company_id={$this->ekasi}")->assertOk()->json('data'))
        ->toMatchArray(['company_name' => 'Ekasi iT Solutions', 'vat_registered' => null, 'quote_prefix' => 'Q-', 'quote_valid_days' => 30, 'vat_rate_bp' => 1500, 'can_change' => true]);
    api('PUT', 'billing/settings', ['company_id' => $this->ekasi, 'vat_registered' => true, 'vat_number' => '123'])->assertStatus(422)
        ->assertJsonPath('errors.vat_number.0', 'A South African VAT number has 10 digits and starts with 4.');
    vatRegistered($this);
    expect(api('GET', "billing/settings?company_id={$this->ekasi}")->json('data'))->toMatchArray(['vat_registered' => true, 'vat_number' => '4123456789', 'quote_prefix' => 'EKA-Q']);

    actAs($this->ws, $this->sipho);
    api('PUT', 'billing/settings', ['company_id' => $this->ekasi, 'vat_number' => '4999999999'])->assertForbidden();
    actAs($this->ws, $this->juloAdmin);
    api('GET', "billing/settings?company_id={$this->ekasi}")->assertForbidden();
});

it('writes a quote with VAT per line, numbers it per company and keeps the totals right', function (): void {
    vatRegistered($this);
    $client = api('POST', 'clients', ['name' => 'Soweto Primary School', 'home_company_id' => $this->ekasi])->assertCreated()->json('data');
    actAs($this->ws, $this->sipho);
    $q = api('POST', 'billing/quotes', ['company_id' => $this->ekasi, 'client_id' => $client['id'], 'title' => 'Campus Wi-Fi'])->assertCreated()->json('data');
    expect($q)->toMatchArray(['number' => 'EKA-Q0001', 'status' => 'draft', 'client_name' => 'Soweto Primary School', 'vat_registered' => true, 'terms' => '50% deposit before work starts.'])
        ->and($q['bill_to']['name'])->toBe('Soweto Primary School')
        ->and($q['company']['vat_number'])->toBe('4123456789');

    $saved = api('PUT', "billing/quotes/{$q['id']}", [
        'lock_version' => $q['lock_version'],
        'bill_to' => ['name' => 'Soweto Primary School', 'email' => 'principal@sowetoprimary.co.za', 'address' => '1 Vilakazi Street', 'vat_number' => '4987654321'],
        'lines' => [
            ['kind' => 'heading', 'description' => 'Equipment'],
            ['kind' => 'item', 'description' => 'Access point', 'quantity_milli' => 24000, 'unit_price_minor' => 189900, 'vat_code' => 'standard'],
            ['kind' => 'item', 'description' => 'Installation', 'quantity_milli' => 16000, 'unit' => 'hour', 'unit_price_minor' => 55000, 'discount_bp' => 1000],
            ['kind' => 'item', 'description' => 'Export freight', 'quantity_milli' => 1000, 'unit_price_minor' => 20000, 'vat_code' => 'zero'],
        ],
    ])->assertOk()->json('data');
    expect($saved['totals'])->toMatchArray(['subtotal_minor' => 4557600 + 792000 + 20000, 'vat_minor' => 683640 + 118800, 'total_minor' => 4557600 + 792000 + 20000 + 683640 + 118800])
        ->and(array_column($saved['totals']['by_code'], 'vat_code'))->toBe(['standard', 'zero'])
        ->and($saved['lines'][0])->toMatchArray(['kind' => 'heading', 'total_minor' => 0])
        ->and($saved['lines'][2])->toMatchArray(['unit' => 'hour', 'net_minor' => 792000])
        ->and($saved['lock_version'])->toBe($q['lock_version'] + 1);

    // Prices including VAT: the same lines total what was typed.
    $incl = api('PUT', "billing/quotes/{$q['id']}", ['prices_include_vat' => true])->json('data');
    expect($incl['totals']['total_minor'])->toBe(4557600 + 792000 + 20000);

    // Somebody else's older copy is refused rather than overwriting.
    api('PUT', "billing/quotes/{$q['id']}", ['lock_version' => $q['lock_version'], 'title' => 'Old'])->assertStatus(409);

    // Bill-to is remembered for the next quote to this client.
    $next = api('POST', 'billing/quotes', ['company_id' => $this->ekasi, 'client_id' => $client['id']])->json('data');
    expect($next['number'])->toBe('EKA-Q0002')
        ->and($next['bill_to'])->toMatchArray(['email' => 'principal@sowetoprimary.co.za', 'vat_number' => '4987654321']);

    // Julocode counts from its own 1.
    actAs($this->ws, $this->juloAdmin);
    expect(api('POST', 'billing/quotes', ['company_id' => $this->julo])->json('data.number'))->toBe('Q-0001');
});

it('charges no VAT for a company that isn’t registered', function (): void {
    actAs($this->ws, $this->sipho);
    $q = api('POST', 'billing/quotes', ['company_id' => $this->ekasi])->json('data');
    $saved = api('PUT', "billing/quotes/{$q['id']}", ['lines' => [['kind' => 'item', 'description' => 'Laptop', 'quantity_milli' => 2000, 'unit_price_minor' => 1500000, 'vat_code' => 'standard']]])->json('data');
    expect($saved['totals'])->toMatchArray(['subtotal_minor' => 3000000, 'vat_minor' => 0, 'total_minor' => 3000000])
        ->and($saved['lines'][0]['vat_code'])->toBe('none');
});

it('starts a quote from a deal with its client and value', function (): void {
    actAs($this->ws, $this->admin);
    $client = api('POST', 'clients', ['name' => 'Orlando Clinic', 'home_company_id' => $this->ekasi])->assertCreated()->json('data');
    actAs($this->ws, $this->sipho);
    $deal = api('POST', 'sales/deals', ['company_id' => $this->ekasi, 'title' => 'Wi-Fi for the clinic', 'value_minor' => 4500000, 'client_id' => $client['id']])->json('data');
    $q = api('POST', 'billing/quotes', ['company_id' => $this->ekasi, 'deal_id' => $deal['id']])->assertCreated()->json('data');
    expect($q)->toMatchArray(['deal_id' => $deal['id'], 'client_id' => $client['id'], 'title' => 'Wi-Fi for the clinic'])
        ->and($q['lines'][0])->toMatchArray(['description' => 'Wi-Fi for the clinic', 'unit_price_minor' => 4500000, 'quantity_milli' => 1000]);
    expect(array_column(api('GET', "billing/quotes?company_id={$this->ekasi}&deal_id={$deal['id']}")->json('data.quotes'), 'id'))->toBe([$q['id']]);

    // The quote shows on the client's page.
    expect(collect(api('GET', "clients/{$client['id']}")->json('data.timeline'))->firstWhere('kind', 'quote'))
        ->toMatchArray(['title' => 'Quote Q-0001: Wi-Fi for the clinic', 'link' => "/quotes/{$q['id']}"]);

    // A deal from another company can't be used.
    actAs($this->ws, $this->juloAdmin);
    api('POST', 'billing/quotes', ['company_id' => $this->julo, 'deal_id' => $deal['id']])->assertStatus(422);
});

it('saves items, finds them by name, and counts how often they’re used', function (): void {
    actAs($this->ws, $this->sipho);
    $ap = api('POST', 'billing/items', ['company_id' => $this->ekasi, 'name' => 'Access point (Wi-Fi 6)', 'unit_price_minor' => 189900])->assertCreated()->json('data');
    api('POST', 'billing/items', ['company_id' => $this->ekasi, 'name' => 'Installation', 'unit' => 'hour', 'unit_price_minor' => 55000])->assertCreated();
    api('POST', 'billing/items', ['company_id' => $this->ekasi, 'name' => 'installation', 'unit_price_minor' => 1])->assertStatus(409);
    expect(array_column(api('GET', "billing/items?company_id={$this->ekasi}&q=wi-fi")->json('data'), 'name'))->toBe(['Access point (Wi-Fi 6)']);

    $q = api('POST', 'billing/quotes', ['company_id' => $this->ekasi])->json('data');
    api('PUT', "billing/quotes/{$q['id']}", ['lines' => [['kind' => 'item', 'description' => 'Access point (Wi-Fi 6)', 'item_id' => $ap['id'], 'quantity_milli' => 3000, 'unit_price_minor' => 189900]]]);
    api('PUT', "billing/quotes/{$q['id']}", ['title' => 'Same lines saved again']);
    expect(api('GET', "billing/items?company_id={$this->ekasi}")->json('data.0'))->toMatchArray(['name' => 'Access point (Wi-Fi 6)', 'used_count' => 1]);

    api('PATCH', "billing/items/{$ap['id']}", ['unit_price_minor' => 199900])->assertOk()->assertJsonPath('data.unit_price_minor', 199900);
    actAs($this->ws, $this->juloAdmin);
    api('PATCH', "billing/items/{$ap['id']}", ['unit_price_minor' => 1])->assertNotFound();
    api('GET', "billing/items?company_id={$this->ekasi}")->assertForbidden();

    // An item from another company on a Julocode quote is dropped, not linked.
    $jq = api('POST', 'billing/quotes', ['company_id' => $this->julo])->json('data');
    expect(api('PUT', "billing/quotes/{$jq['id']}", ['lines' => [['kind' => 'item', 'description' => 'x', 'item_id' => $ap['id'], 'quantity_milli' => 1000, 'unit_price_minor' => 1]]])->json('data.lines.0.item_id'))->toBeNull();
});

it('suggests lines from a description, priced only from saved items or amounts in the text', function (): void {
    actAs($this->ws, $this->sipho);
    $ap = api('POST', 'billing/items', ['company_id' => $this->ekasi, 'name' => 'Access point', 'unit_price_minor' => 189900])->json('data');

    // Without AI: one line per part, quantities read, items matched.
    $plain = api('POST', 'billing/quotes/write-lines', ['company_id' => $this->ekasi, 'text' => "24 access point\n3 days cabling"])->assertOk()->json('data');
    expect($plain['from_ai'])->toBeFalse()
        ->and($plain['lines'][0])->toMatchArray(['quantity_milli' => 24000, 'item_id' => $ap['id'], 'unit_price_minor' => 189900, 'needs_price' => false])
        ->and($plain['lines'][1])->toMatchArray(['quantity_milli' => 3000, 'description' => 'days cabling', 'unit_price_minor' => 0, 'needs_price' => true]);

    // Nothing was saved.
    expect(api('GET', "billing/quotes?company_id={$this->ekasi}")->json('data.quotes'))->toBe([]);

    actAs($this->ws, $this->staff);
    api('POST', 'billing/quotes/write-lines', ['company_id' => $this->ekasi, 'text' => '24 access points'])->assertForbidden();
});

it('uses the AI’s lines but never a price it made up', function (): void {
    // Bound before the first request: the controller keeps what it was given.
    aiAnswers('{"lines":[{"description":"Access points","quantity":24,"item":"access point","amount":null},{"description":"Cabling for block B","quantity":1,"item":null,"amount":"R 7 500"},{"description":"Site survey","quantity":1,"item":null,"amount":"2500"}]}');
    actAs($this->ws, $this->sipho);
    $ap = api('POST', 'billing/items', ['company_id' => $this->ekasi, 'name' => 'Access point', 'unit_price_minor' => 189900])->json('data');
    $ai = api('POST', 'billing/quotes/write-lines', ['company_id' => $this->ekasi, 'text' => 'Install 24 access points at Soweto Primary, plus cabling for block B at R7 500 and a site survey'])->json('data');
    expect($ai['from_ai'])->toBeTrue()
        ->and($ai['lines'][0])->toMatchArray(['item_id' => $ap['id'], 'unit_price_minor' => 189900, 'quantity_milli' => 24000])
        ->and($ai['lines'][1])->toMatchArray(['unit_price_minor' => 750000, 'needs_price' => false])
        ->and($ai['lines'][2])->toMatchArray(['unit_price_minor' => 0, 'needs_price' => true]);
});

it('duplicates a quote with a new number, and removes drafts', function (): void {
    actAs($this->ws, $this->sipho);
    $q = api('POST', 'billing/quotes', ['company_id' => $this->ekasi, 'title' => 'Printers'])->json('data');
    api('PUT', "billing/quotes/{$q['id']}", ['lines' => [['kind' => 'item', 'description' => 'Printer', 'quantity_milli' => 2000, 'unit_price_minor' => 450000]]]);
    $copy = api('POST', "billing/quotes/{$q['id']}/duplicate")->assertCreated()->json('data');
    expect($copy)->toMatchArray(['number' => 'Q-0002', 'title' => 'Printers'])
        ->and($copy['totals']['total_minor'])->toBe(900000);
    api('DELETE', "billing/quotes/{$copy['id']}")->assertNoContent();
    api('GET', "billing/quotes/{$copy['id']}")->assertNotFound();
});

it('lets staff see nothing by default, and keeps each company’s and group’s quotes apart', function (): void {
    actAs($this->ws, $this->sipho);
    $q = api('POST', 'billing/quotes', ['company_id' => $this->ekasi, 'title' => 'Ekasi only'])->json('data');

    actAs($this->ws, $this->staff);
    api('GET', "billing/quotes?company_id={$this->ekasi}")->assertForbidden();
    api('GET', "billing/quotes/{$q['id']}")->assertNotFound();

    actAs($this->ws, $this->juloAdmin);
    api('GET', "billing/quotes/{$q['id']}")->assertNotFound();
    api('PUT', "billing/quotes/{$q['id']}", ['title' => 'Taken'])->assertNotFound();
    api('DELETE', "billing/quotes/{$q['id']}")->assertNotFound();
    api('POST', 'billing/quotes', ['company_id' => $this->ekasi])->assertForbidden();

    $other = Workspace::create();
    actAs($other, $other->owner);
    $origin = 'http://'.$other->host();
    $this->withHeader('Origin', $origin)->getJson($other->url("billing/quotes/{$q['id']}"))->assertNotFound();
    $this->withHeader('Origin', $origin)->putJson($other->url("billing/quotes/{$q['id']}"), ['title' => 'Taken'])->assertNotFound();
    $this->withHeader('Origin', $origin)->postJson($other->url("billing/quotes/{$q['id']}/duplicate"))->assertNotFound();
    $this->withHeader('Origin', $origin)->getJson($other->url("billing/quotes?company_id={$this->ekasi}"))->assertForbidden();
    $mine = (string) array_values($other->companies)[0];
    expect($this->withHeader('Origin', $origin)->getJson($other->url("billing/quotes?company_id={$mine}"))->assertOk()->json('data.quotes'))->toBe([]);
});
