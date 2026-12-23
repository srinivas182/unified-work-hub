<?php

declare(strict_types=1);

use App\Modules\Purchasing\Notifications\SupplierNews;
use App\Support\Mail\DocumentEmail;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\Workspace;

beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    Storage::fake('local');
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->julo = $this->ws->companyId('Julocode');
    $this->buyer = $this->ws->addMember('finance', 'Ekasi iT Solutions');
    $this->thabo = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->juloAdmin = $this->ws->addMember('company_admin', 'Julocode');
    actAs($this->ws, $this->buyer);
});

/** A sent order from a company to a supplier, as whoever is signed in. */
function orderTo(object $t, string $company, ?string $supplierId, string $email = 'orders@builders.example'): array
{
    $o = api('POST', 'purchasing/orders', ['company_id' => $company])->assertCreated()->json('data');
    api('PUT', "purchasing/orders/{$o['id']}", ($supplierId ? ['supplier_id' => $supplierId] : ['supplier' => ['name' => 'Builders Warehouse']])
        + ['lines' => [['description' => 'Cat6 cable', 'quantity_milli' => 2000, 'unit_price_minor' => 189900]]])->assertOk();

    return api('POST', "purchasing/orders/{$o['id']}/send", ['channel' => 'email', 'to' => $email])->assertOk()->json('data');
}

function portalToken(): string
{
    $mail = null;
    Mail::assertSent(DocumentEmail::class, function (DocumentEmail $m) use (&$mail): bool {
        $mail = $m;

        return $m->url !== null && str_contains($m->url, '/s/');
    });
    preg_match('#/s/([A-Za-z0-9]{48})#', (string) $mail->url, $m);

    return $m[1];
}

function portal(object $t, string $method, string $path, array $body = []): TestResponse
{
    return $t->withHeader('Origin', $t->origin)->json($method, 'http://'.$t->ws->host().'/api/v1/supplier-links/'.$path, $body);
}

it('keeps one supplier for the whole group, warns about duplicates, and shows names to people asking', function (): void {
    $s = api('POST', 'purchasing/suppliers', ['name' => 'Builders Warehouse', 'email' => 'Orders@Builders.example', 'vat_number' => '4987654321', 'bbbee_level' => 2,
        'company_ids' => [$this->ekasi]])->assertCreated()->json('data');
    expect($s)->toMatchArray(['email' => 'orders@builders.example', 'companies' => [['id' => $this->ekasi, 'name' => 'Ekasi iT Solutions']]]);
    api('POST', 'purchasing/suppliers', ['name' => 'Builders (again)', 'vat_number' => '4987654321'])->assertStatus(409)->assertJsonPath('existing.id', $s['id']);
    api('POST', 'purchasing/suppliers', ['name' => 'Builders (again)', 'vat_number' => '4987654321', 'force' => true])->assertCreated();

    // Julocode buys from the same record; it now shows both companies.
    actAs($this->ws, $this->juloAdmin);
    expect(collect(api('GET', 'purchasing/suppliers')->json('data.suppliers'))->pluck('name')->all())->toContain('Builders Warehouse');
    orderTo($this, $this->julo, $s['id']);
    expect(api('GET', "purchasing/suppliers/{$s['id']}")->json('data.companies'))->toHaveCount(2);

    // Staff who only ask to buy see names, not the list.
    actAs($this->ws, $this->thabo);
    api('GET', 'purchasing/suppliers')->assertForbidden();
    api('POST', 'purchasing/suppliers', ['name' => 'Mine'])->assertForbidden();
    expect(api('GET', 'purchasing/suppliers/search?q=wareh')->json('data.0'))->toMatchArray(['id' => $s['id'], 'name' => 'Builders Warehouse']);
    $r = api('POST', 'purchasing/requests', ['company_id' => $this->ekasi, 'title' => 'Cable', 'supplier_id' => $s['id']])->assertCreated()->json('data');
    expect($r['supplier'])->toMatchArray(['id' => $s['id'], 'name' => 'Builders Warehouse', 'email' => 'orders@builders.example']);

    // Another workspace never sees them.
    $other = Workspace::create('Other Group', ['Other Co']);
    actAs($other, $other->addMember('company_owner', 'Other Co'));
    $this->withHeader('Origin', 'http://'.$other->host())->getJson('http://'.$other->host()."/api/v1/purchasing/suppliers/{$s['id']}")->assertNotFound();
    expect($this->withHeader('Origin', 'http://'.$other->host())->getJson('http://'.$other->host().'/api/v1/purchasing/suppliers')->json('data.suppliers'))->toBe([]);
});

it('adds the supplier when an order is emailed, and the supplier accepts it from their portal', function (): void {
    $o = orderTo($this, $this->ekasi, null);
    expect($o['supplier_id'])->not->toBeNull();
    $token = portalToken();
    Mail::assertSent(DocumentEmail::class, fn (DocumentEmail $m): bool => $m->buttonLabel === 'Open the order' && str_ends_with((string) $m->url, '/orders/'.$o['id']));
    expect(api('GET', "purchasing/suppliers/{$o['supplier_id']}")->json('data'))->toMatchArray(['name' => 'Builders Warehouse', 'email' => 'orders@builders.example']);

    // Julocode orders from them too; the supplier sees both companies' orders in one place.
    actAs($this->ws, $this->juloAdmin);
    $j = orderTo($this, $this->julo, $o['supplier_id']);
    $home = portal($this, 'GET', $token)->assertOk()->json('data');
    expect($home['group'])->toBe('Gatsheni Holdings')
        ->and(collect($home['orders'])->pluck('company')->sort()->values()->all())->toBe(['Ekasi iT Solutions', 'Julocode'])
        ->and($home['orders'][0]['needs_answer'])->toBeTrue()
        ->and($home['document_status'])->toBe(['bbbee' => 'missing', 'tax_clearance' => 'missing']);

    $page = portal($this, 'GET', "{$token}/orders/{$o['id']}")->assertOk()->json('data');
    expect($page)->toMatchArray(['number' => 'PO-0001', 'company' => 'Ekasi iT Solutions', 'can_answer' => true])->and($page['lines'][0]['description'])->toBe('Cat6 cable');
    expect(portal($this, 'GET', "{$token}/orders/{$o['id']}/pdf")->assertOk()->headers->get('Content-Type'))->toBe('application/pdf');

    portal($this, 'POST', "{$token}/orders/{$j['id']}/answer", ['accept' => false, 'name' => 'Pieter'])->assertUnprocessable(); // a reason is needed
    portal($this, 'POST', "{$token}/orders/{$j['id']}/answer", ['accept' => false, 'name' => 'Pieter', 'note' => 'Out of stock until February'])->assertOk();
    $promise = Carbon::now('Africa/Johannesburg')->addDays(5)->toDateString();
    $answered = portal($this, 'POST', "{$token}/orders/{$o['id']}/answer", ['accept' => true, 'name' => 'Pieter', 'promised_on' => $promise])->assertOk()->json('data');
    expect($answered)->toMatchArray(['answer' => 'accepted', 'promised_on' => $promise]);
    Notification::assertSentTo($this->buyer, SupplierNews::class, fn (SupplierNews $n): bool => $n->kind === 'accepted' && $n->number === 'PO-0001');
    Notification::assertSentTo($this->juloAdmin, SupplierNews::class, fn (SupplierNews $n): bool => $n->kind === 'declined' && $n->detail === 'Out of stock until February');

    actAs($this->ws, $this->buyer);
    expect(api('GET', "purchasing/orders/{$o['id']}")->json('data.supplier_answer'))->toMatchArray(['answer' => 'accepted', 'promised_on' => $promise]);

    // Once goods arrive, the answer can't change.
    $lineId = api('GET', "purchasing/orders/{$o['id']}")->json('data.lines.0.id');
    api('POST', "purchasing/orders/{$o['id']}/receive", ['lines' => [['line_id' => $lineId, 'quantity_milli' => 1000]]])->assertCreated();
    portal($this, 'POST', "{$token}/orders/{$o['id']}/answer", ['accept' => false, 'name' => 'Pieter', 'note' => 'x'])->assertStatus(409);
});

it('talks about an order in both directions', function (): void {
    $o = orderTo($this, $this->ekasi, null);
    $token = portalToken();
    $mine = api('POST', "purchasing/orders/{$o['id']}/messages", ['body' => 'Can you deliver before 10?'])->assertCreated()->json('data');
    expect($mine['messages'][0])->toMatchArray(['from' => 'staff', 'body' => 'Can you deliver before 10?']);
    Mail::assertSent(DocumentEmail::class, fn (DocumentEmail $m): bool => $m->buttonLabel === 'Reply' && $m->message === 'Can you deliver before 10?' && $m->pdf === null);

    $back = portal($this, 'POST', "{$token}/orders/{$o['id']}/messages", ['name' => 'Pieter', 'body' => 'Yes, the truck leaves at 7.'])->assertCreated()->json('data');
    expect(array_column($back['messages'], 'from'))->toBe(['staff', 'supplier']);
    Notification::assertSentTo($this->buyer, SupplierNews::class, fn (SupplierNews $n): bool => $n->kind === 'message' && $n->detail === 'Yes, the truck leaves at 7.');
});

it('lets the supplier send documents and update details, and refuses bad or old links', function (): void {
    $o = orderTo($this, $this->ekasi, null);
    $token = portalToken();
    $soon = Carbon::now('Africa/Johannesburg')->addDays(20)->toDateString();
    $doc = portal($this, 'POST', "{$token}/documents", ['kind' => 'bbbee', 'expires_on' => $soon,
        'file' => UploadedFile::fake()->createWithContent('bbbee.pdf', "%PDF-1.4\n%\xe2\xe3\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF")])->assertCreated()->json('data');
    expect($doc)->toMatchArray(['kind' => 'bbbee', 'state' => 'expiring']);
    portal($this, 'PUT', "{$token}/details", ['contact_name' => 'Pieter van Wyk', 'bbbee_level' => 3, 'vat_number' => '4111111111'])->assertOk();
    portal($this, 'PUT', "{$token}/details", ['vat_number' => '123'])->assertUnprocessable();

    $row = collect(api('GET', 'purchasing/suppliers')->json('data.suppliers'))->firstWhere('id', $o['supplier_id']);
    expect($row)->toMatchArray(['contact_name' => 'Pieter van Wyk', 'bbbee_level' => 3, 'documents' => ['bbbee' => 'expiring', 'tax_clearance' => 'missing']])
        ->and($row['spend_12m_minor'])->toBe(379800);
    $this->get(api('GET', "purchasing/suppliers/{$o['supplier_id']}")->json('data.documents.0.url'))->assertOk();

    portal($this, 'GET', str_repeat('x', 48))->assertNotFound();
    $this->travel(91)->days();
    portal($this, 'GET', $token)->assertNotFound();
});

it('keeps each supplier to their own orders', function (): void {
    $a = orderTo($this, $this->ekasi, null, 'a@one.example');
    $tokenA = portalToken();
    $other = api('POST', 'purchasing/suppliers', ['name' => 'Other Supplier', 'email' => 'b@two.example'])->assertCreated()->json('data');
    $b = orderTo($this, $this->ekasi, $other['id'], 'b@two.example');
    portal($this, 'GET', "{$tokenA}/orders/{$b['id']}")->assertNotFound();
    portal($this, 'POST', "{$tokenA}/orders/{$b['id']}/answer", ['accept' => true, 'name' => 'x'])->assertNotFound();
    expect(collect(portal($this, 'GET', $tokenA)->json('data.orders'))->pluck('id')->all())->toBe([$a['id']]);
});
