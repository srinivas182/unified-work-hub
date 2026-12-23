<?php

declare(strict_types=1);

use App\Modules\Purchasing\Events\GoodsReceived;
use App\Modules\Purchasing\Events\PurchaseOrderSent;
use App\Modules\Purchasing\Notifications\PurchaseNews;
use App\Support\Ai\DocumentReader;
use App\Support\Mail\DocumentEmail;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Workspace;

final class PurchasingTestReader implements DocumentReader
{
    /** @var list<string> */
    public array $seen = [];

    public function available(): bool
    {
        return true;
    }

    public function read(string $system, string $prompt, string $mime, string $bytes, int $maxTokens = 2000): string
    {
        $this->seen[] = $mime;

        return 'Here it is: {"title": "Cable and connectors for block B", "supplier": "Builders Warehouse", "prices_include_vat": true, '
            .'"lines": [{"description": "Cat6 cable, 305 m box", "quantity": 2, "price_each": 1899.00}, {"description": "RJ45 connectors (100)", "quantity": 1, "price_each": null}]}';
    }
}

beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    Storage::fake('local');
    $this->reader = new PurchasingTestReader;
    app()->instance(DocumentReader::class, $this->reader);
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->julo = $this->ws->companyId('Julocode');
    $this->boss = $this->ws->addMember('company_owner', 'Ekasi iT Solutions');
    $this->buyer = $this->ws->addMember('finance', 'Ekasi iT Solutions');
    $this->thabo = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->lerato = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->juloAdmin = $this->ws->addMember('company_admin', 'Julocode');
    actAs($this->ws, $this->boss);
    api('PUT', 'billing/settings', ['company_id' => $this->ekasi, 'vat_registered' => true, 'vat_number' => '4123456789', 'legal_name' => 'Ekasi iT Solutions (Pty) Ltd'])->assertOk();
    api('PUT', 'purchasing/settings', ['company_id' => $this->ekasi, 'order_prefix' => 'EKA-PO', 'deliver_to' => '12 Vilakazi Street, Orlando West', 'order_terms' => 'Deliver weekdays 8–4.'])->assertOk();
    actAs($this->ws, $this->thabo);
});

function photo(object $t, string $for = 'request', string $company = ''): array
{
    return api('POST', 'purchasing/photos', ['company_id' => $company ?: $t->ekasi, 'for' => $for, 'file' => UploadedFile::fake()->image('shelf.jpg', 40, 40)])
        ->assertCreated()->json('data');
}

/** Approves the pending purchase approval as the company owner. */
function approvePurchase(object $t, string $decision = 'approve'): void
{
    actAs($t->ws, $t->boss);
    $request = collect(api('GET', 'approvals')->json('data'))->firstWhere('subject_type', 'purchase');
    api('POST', "approvals/{$request['id']}/decide", ['decision' => $decision] + ($decision === 'reject' ? ['comment' => 'Too much'] : []))->assertOk();
}

/** An approved request turned into a sent order, as the buyer. */
function sentOrder(object $t): array
{
    $r = api('POST', 'purchasing/requests', ['company_id' => $t->ekasi, 'title' => 'Cable', 'ask' => true, 'supplier_name' => 'Builders Warehouse',
        'lines' => [['description' => 'Cat6 cable', 'quantity_milli' => 2000, 'unit_price_minor' => 189900], ['description' => 'Connectors', 'quantity_milli' => 10000, 'unit_price_minor' => 1000]]])->json('data');
    approvePurchase($t);
    actAs($t->ws, $t->buyer);
    $o = api('POST', "purchasing/requests/{$r['id']}/order")->assertCreated()->json('data');

    return api('POST', "purchasing/orders/{$o['id']}/send", ['channel' => 'shared'])->assertOk()->json('data');
}

it('runs the whole buying flow from photo to order', function (): void {
    Event::fake([PurchaseOrderSent::class]);
    $p = photo($this);
    $r = api('POST', 'purchasing/requests', ['company_id' => $this->ekasi, 'title' => 'Cable and connectors', 'supplier_name' => 'Builders Warehouse', 'ask' => true,
        'photo_ids' => [$p['id']], 'lines' => [
            ['description' => 'Cat6 cable, 305 m box', 'quantity_milli' => 2000, 'unit_price_minor' => 189900],
            ['description' => 'RJ45 connectors (100)', 'quantity_milli' => 1000, 'unit_price_minor' => 34500]]])->assertCreated()->json('data');
    expect($r)->toMatchArray(['number' => 'PR-0001', 'status' => 'awaiting_approval'])
        ->and($r['totals'])->toBe(['subtotal_minor' => 360261, 'vat_minor' => 54039, 'total_minor' => 414300]);

    approvePurchase($this);
    Notification::assertSentTo($this->thabo, PurchaseNews::class, fn (PurchaseNews $n): bool => $n->kind === 'approved');

    actAs($this->ws, $this->buyer);
    $o = api('POST', "purchasing/requests/{$r['id']}/order")->assertCreated()->json('data');
    expect($o)->toMatchArray(['number' => 'EKA-PO0001', 'status' => 'draft', 'deliver_to' => '12 Vilakazi Street, Orlando West'])
        ->and($o['totals']['total_minor'])->toBe(414300);
    api('POST', "purchasing/requests/{$r['id']}/order")->assertStatus(409);

    $o = api('PUT', "purchasing/orders/{$o['id']}", ['supplier' => ['name' => 'Builders Warehouse', 'email' => 'orders@builders.example'], 'expected_on' => '2027-01-08'])->assertOk()->json('data');
    $sent = api('POST', "purchasing/orders/{$o['id']}/send", ['channel' => 'email', 'to' => 'orders@builders.example', 'message' => 'Please call before delivery.'])->assertOk()->json('data');
    expect($sent)->toMatchArray(['status' => 'sent', 'sent_via' => 'email', 'can_edit' => false, 'can_receive' => true]);
    Mail::assertSent(DocumentEmail::class, fn (DocumentEmail $m): bool => $m->hasTo('orders@builders.example') && $m->number === 'EKA-PO0001'
        && str_ends_with((string) $m->url, '/orders/'.$o['id']) && str_starts_with((string) $m->pdf, '%PDF') && $m->subjectLine === 'Purchase order EKA-PO0001 from Ekasi iT Solutions (Pty) Ltd');
    Event::assertDispatched(PurchaseOrderSent::class, fn (PurchaseOrderSent $e): bool => $e->totalMinor === 414300 && $e->number === 'EKA-PO0001');
    Notification::assertSentTo($this->thabo, PurchaseNews::class, fn (PurchaseNews $n): bool => $n->kind === 'ordered' && $n->orderNumber === 'EKA-PO0001');
    api('PUT', "purchasing/orders/{$o['id']}", ['title' => 'Changed'])->assertStatus(409);

    $pdf = api('GET', "purchasing/orders/{$o['id']}/pdf")->assertOk();
    expect($pdf->headers->get('Content-Type'))->toBe('application/pdf');

    // Thabo can follow his request through to the order.
    actAs($this->ws, $this->thabo);
    expect(api('GET', "purchasing/requests/{$r['id']}")->json('data'))->toMatchArray(['status' => 'ordered', 'order' => ['id' => $o['id'], 'number' => 'EKA-PO0001', 'status' => 'sent']]);
    api('GET', "purchasing/orders/{$o['id']}")->assertOk();
});

it('reads a photo into a suggested request, never inventing a price', function (): void {
    $p = photo($this);
    $suggested = api('POST', "purchasing/photos/{$p['id']}/read")->assertOk()->json('data');
    expect($suggested)->toMatchArray(['title' => 'Cable and connectors for block B', 'supplier_name' => 'Builders Warehouse', 'prices_include_vat' => true])
        ->and($suggested['lines'][0])->toBe(['description' => 'Cat6 cable, 305 m box', 'quantity_milli' => 2000, 'unit_price_minor' => 189900])
        ->and($suggested['lines'][1]['unit_price_minor'])->toBeNull()
        ->and($this->reader->seen)->toBe(['image/jpeg']);

    // Someone else's photo can't be read or attached.
    actAs($this->ws, $this->lerato);
    api('POST', "purchasing/photos/{$p['id']}/read")->assertNotFound();
    api('POST', 'purchasing/requests', ['company_id' => $this->ekasi, 'title' => 'Mine', 'photo_ids' => [$p['id']]])->assertUnprocessable();
});

it('approves small requests straight away, and lets a declined request be changed and asked again', function (): void {
    actAs($this->ws, $this->boss);
    api('PUT', 'purchasing/settings', ['company_id' => $this->ekasi, 'approve_below_minor' => 100000])->assertOk();
    actAs($this->ws, $this->thabo);
    $small = api('POST', 'purchasing/requests', ['company_id' => $this->ekasi, 'title' => 'Printer paper', 'ask' => true,
        'lines' => [['description' => 'A4 paper, box', 'quantity_milli' => 2000, 'unit_price_minor' => 32000]]])->json('data');
    expect($small['status'])->toBe('approved')->and(array_column($small['history'], 'kind'))->toBe(['created', 'approved_automatically']);

    $big = api('POST', 'purchasing/requests', ['company_id' => $this->ekasi, 'title' => 'Laptop', 'ask' => true,
        'lines' => [['description' => 'Laptop', 'quantity_milli' => 1000, 'unit_price_minor' => 1800000]]])->json('data');
    expect($big['status'])->toBe('awaiting_approval');
    approvePurchase($this, 'reject');
    Notification::assertSentTo($this->thabo, PurchaseNews::class, fn (PurchaseNews $n): bool => $n->kind === 'declined');

    actAs($this->ws, $this->thabo);
    $again = api('PUT', "purchasing/requests/{$big['id']}", ['lines' => [['description' => 'Laptop (smaller)', 'quantity_milli' => 1000, 'unit_price_minor' => 1200000]]])->assertOk()->json('data');
    expect($again)->toMatchArray(['status' => 'draft', 'can_edit' => true]);
    expect(api('POST', "purchasing/requests/{$big['id']}/submit")->assertOk()->json('data.status'))->toBe('awaiting_approval');
});

it('records goods in more than one delivery, never more than ordered, and tells the person who asked', function (): void {
    Event::fake([GoodsReceived::class]);
    $o = sentOrder($this);
    [$cable, $plugs] = $o['lines'];

    // Thabo (staff) receives on site, with a photo of the delivery note.
    actAs($this->ws, $this->thabo);
    expect(collect(api('GET', "purchasing/orders?company_id={$this->ekasi}")->json('data.orders'))->pluck('number')->all())->toBe(['EKA-PO0001']);
    api('POST', "purchasing/orders/{$o['id']}/receive", ['lines' => [['line_id' => $cable['id'], 'quantity_milli' => 3000]]])->assertUnprocessable();
    api('POST', "purchasing/orders/{$o['id']}/receive", ['lines' => [['line_id' => $cable['id'], 'quantity_milli' => 0]]])->assertUnprocessable();
    $note = photo($this, 'receipt');
    $part = api('POST', "purchasing/orders/{$o['id']}/receive", ['note' => 'Connectors to follow', 'photo_ids' => [$note['id']], 'lines' => [
        ['line_id' => $cable['id'], 'quantity_milli' => 2000], ['line_id' => $plugs['id'], 'quantity_milli' => 4000, 'problem' => 'Only 4 boxes came']]])->assertCreated()->json('data');
    expect($part)->toMatchArray(['status' => 'part_received', 'can_receive' => true])
        ->and($part['receipts'][0])->toMatchArray(['number' => 'GRN-0001', 'note' => 'Connectors to follow'])
        ->and($part['receipts'][0]['photos'])->toHaveCount(1)
        ->and($part['receipts'][0]['lines'][1])->toBe(['description' => 'Connectors', 'quantity_milli' => 4000, 'problem' => 'Only 4 boxes came'])
        ->and(array_column($part['lines'], 'received_milli'))->toBe([2000, 4000]);
    Notification::assertSentTo($this->thabo, PurchaseNews::class, fn (PurchaseNews $n): bool => $n->kind === 'part_arrived');
    api('POST', "purchasing/orders/{$o['id']}/receive", ['lines' => [['line_id' => $plugs['id'], 'quantity_milli' => 7000]]])->assertUnprocessable();

    $done = api('POST', "purchasing/orders/{$o['id']}/receive", ['lines' => [['line_id' => $plugs['id'], 'quantity_milli' => 6000]]])->assertCreated()->json('data');
    expect($done)->toMatchArray(['status' => 'received', 'can_receive' => false, 'received_minor' => $done['totals']['total_minor']])
        ->and($done['receipts'][1]['number'])->toBe('GRN-0002');
    Event::assertDispatchedTimes(GoodsReceived::class, 2);
    Event::assertDispatched(GoodsReceived::class, fn (GoodsReceived $e): bool => $e->complete && $e->valueMinor === 6000);
    Notification::assertSentTo($this->thabo, PurchaseNews::class, fn (PurchaseNews $n): bool => $n->kind === 'arrived');
    api('POST', "purchasing/orders/{$o['id']}/receive", ['lines' => [['line_id' => $plugs['id'], 'quantity_milli' => 1000]]])->assertStatus(409);
});

it('closes a short delivery, and cancels an order only before anything arrives', function (): void {
    $o = sentOrder($this);
    api('POST', "purchasing/orders/{$o['id']}/close", ['reason' => 'x'])->assertStatus(409);
    $cancelled = api('POST', "purchasing/orders/{$o['id']}/cancel", ['reason' => 'Supplier out of stock'])->assertOk()->json('data');
    expect($cancelled['status'])->toBe('cancelled');
    $request = api('GET', "purchasing/requests/{$o['request']['id']}")->json('data');
    expect($request)->toMatchArray(['status' => 'approved', 'order' => null, 'can_order' => true]);

    $again = api('POST', "purchasing/requests/{$o['request']['id']}/order")->assertCreated()->json('data');
    expect($again['number'])->toBe('EKA-PO0002');
    api('POST', "purchasing/orders/{$again['id']}/send", ['channel' => 'shared'])->assertOk();
    api('POST', "purchasing/orders/{$again['id']}/receive", ['lines' => [['line_id' => $again['lines'][0]['id'], 'quantity_milli' => 1000]]])->assertCreated();
    api('POST', "purchasing/orders/{$again['id']}/cancel")->assertStatus(409);
    expect(api('POST', "purchasing/orders/{$again['id']}/close", ['reason' => 'The rest isn’t coming'])->assertOk()->json('data'))
        ->toMatchArray(['status' => 'closed', 'closed_reason' => 'The rest isn’t coming']);
});

it('shows photos through short signed links and refuses other files', function (): void {
    $p = photo($this);
    $res = $this->get($p['url'])->assertOk();
    expect($res->headers->get('Content-Type'))->toBe('image/jpeg')
        ->and($res->headers->get('Content-Disposition'))->toStartWith('inline')
        ->and($res->headers->get('X-Content-Type-Options'))->toBe('nosniff');
    $this->get(preg_replace('/signature=[^&]+/', 'signature=nope', $p['url']))->assertForbidden();

    $pdf = api('POST', 'purchasing/photos', ['company_id' => $this->ekasi, 'for' => 'request', 'file' => UploadedFile::fake()->createWithContent('quote.pdf', "%PDF-1.4\n%\xe2\xe3\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF")])->assertCreated()->json('data');
    expect($pdf['shows_inline'])->toBeFalse();
    expect($this->get($pdf['url'])->headers->get('Content-Disposition'))->toStartWith('attachment');
    api('POST', 'purchasing/photos', ['company_id' => $this->ekasi, 'for' => 'request', 'file' => UploadedFile::fake()->createWithContent('run.html', '<script>alert(1)</script>')])->assertUnprocessable();
});

it('keeps requests and orders to the right people, companies and workspaces', function (): void {
    $mine = api('POST', 'purchasing/requests', ['company_id' => $this->ekasi, 'title' => 'Drill bits'])->assertCreated()->json('data');

    // Another staff member sees only their own requests and can't order.
    actAs($this->ws, $this->lerato);
    api('GET', "purchasing/requests/{$mine['id']}")->assertNotFound();
    expect(api('GET', "purchasing/requests?company_id={$this->ekasi}&show=all")->json('data.requests'))->toBe([]);
    api('PUT', "purchasing/requests/{$mine['id']}", ['title' => 'Mine now'])->assertNotFound();
    api('POST', 'purchasing/orders', ['company_id' => $this->ekasi])->assertForbidden();
    api('PUT', 'purchasing/settings', ['company_id' => $this->ekasi, 'approve_below_minor' => 99999999])->assertForbidden();

    // Staff who receive don't see draft orders.
    actAs($this->ws, $this->buyer);
    $draft = api('POST', 'purchasing/orders', ['company_id' => $this->ekasi])->assertCreated()->json('data');
    actAs($this->ws, $this->lerato);
    api('GET', "purchasing/orders/{$draft['id']}")->assertNotFound();

    // Julocode can't see Ekasi's purchasing at all.
    actAs($this->ws, $this->juloAdmin);
    api('GET', "purchasing/requests/{$mine['id']}")->assertNotFound();
    api('GET', "purchasing/orders/{$draft['id']}")->assertNotFound();
    api('GET', "purchasing/requests?company_id={$this->ekasi}")->assertForbidden();
    api('GET', "purchasing/orders?company_id={$this->ekasi}")->assertForbidden();
    api('POST', 'purchasing/photos', ['company_id' => $this->ekasi, 'for' => 'request', 'file' => UploadedFile::fake()->image('x.jpg')])->assertForbidden();

    // Another workspace can't reach them by id either.
    $other = Workspace::create('Other Group', ['Other Co']);
    actAs($other, $other->addMember('company_owner', 'Other Co'));
    $this->withHeader('Origin', 'http://'.$other->host())->getJson('http://'.$other->host()."/api/v1/purchasing/requests/{$mine['id']}")->assertNotFound();
    $this->withHeader('Origin', 'http://'.$other->host())->getJson('http://'.$other->host()."/api/v1/purchasing/orders/{$draft['id']}")->assertNotFound();
});
