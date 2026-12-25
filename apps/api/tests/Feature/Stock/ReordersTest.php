<?php

declare(strict_types=1);

use App\Modules\Stock\Notifications\StockNews;
use App\Modules\Stock\Services\Reorders;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * Sprint 40B (ADR-0113): running low opens a reorder and tells the right
 * people; one tap asks to buy from the preferred supplier; the delivery goes
 * straight into stock at the order's price and the reorder closes.
 */

beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->admin = $this->ws->addMember('company_admin', 'Ekasi iT Solutions');
    actAs($this->ws, $this->admin);
    $this->store = api('POST', 'stock/locations', ['company_id' => $this->ekasi, 'name' => 'Main store', 'kind' => 'store'])->assertCreated()->json('data');
    $this->vanDriver = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->van = api('POST', 'stock/locations', ['company_id' => $this->ekasi, 'name' => 'Van 1', 'kind' => 'van', 'holder_id' => $this->vanDriver->id])->assertCreated()->json('data');
    $this->supplier = api('POST', 'purchasing/suppliers', ['name' => 'Rectron', 'email' => 'orders@rectron.example', 'company_ids' => [$this->ekasi]])->assertCreated()->json('data');
    $this->cable = api('POST', 'stock/items', ['company_id' => $this->ekasi, 'sku' => 'CAT6-305', 'name' => 'Cat6 cable, 305 m box', 'unit' => 'box',
        'cost_minor' => 180000, 'supplier_id' => $this->supplier['id'], 'reorder_level_milli' => 4000, 'reorder_to_milli' => 10000])->assertCreated()->json('data');
    api('POST', 'stock/receive', ['company_id' => $this->ekasi, 'location_id' => $this->store['id'], 'lines' => [['item_id' => $this->cable['id'], 'quantity_milli' => 8000]]])->assertCreated();
});

it('works out how much to order back up to', function (): void {
    expect(Reorders::topUp(3000, 4000, 10000))->toBe(7000)
        ->and(Reorders::topUp(3500, 4000, null))->toBe(5000) // to twice the level, whole units
        ->and(Reorders::topUp(-2000, 1000, 2000))->toBe(4000);
});

it('opens a reorder when stock gets down to its level, tells the buyers once, and closes when it is back up', function (): void {
    expect(api('GET', "stock/reorders?company_id={$this->ekasi}")->json('data.buy'))->toBe([]);
    api('POST', "stock/items/{$this->cable['id']}/adjust", ['location_id' => $this->store['id'], 'on_hand_milli' => 3000, 'reason' => 'Damaged'])->assertOk();

    $buy = api('GET', "stock/reorders?company_id={$this->ekasi}")->assertOk()->json('data.buy');
    expect($buy)->toHaveCount(1)
        ->and($buy[0])->toMatchArray(['name' => 'Cat6 cable, 305 m box', 'kind' => 'buy', 'on_hand_milli' => 3000, 'suggested_milli' => 7000, 'supplier' => 'Rectron', 'place' => null]);
    Notification::assertSentTo($this->admin, StockNews::class, fn (StockNews $n): bool => $n->kind === 'buy' && $n->sentence() === 'Running low: Cat6 cable, 305 m box');

    // Going lower updates the same reorder; nobody is told twice.
    api('POST', "stock/items/{$this->cable['id']}/adjust", ['location_id' => $this->store['id'], 'on_hand_milli' => 2000, 'reason' => 'Damaged'])->assertOk();
    expect(api('GET', "stock/reorders?company_id={$this->ekasi}")->json('data.buy.0.suggested_milli'))->toBe(8000);
    Notification::assertSentToTimes($this->admin, StockNews::class, 1);

    api('POST', 'stock/receive', ['company_id' => $this->ekasi, 'location_id' => $this->store['id'], 'lines' => [['item_id' => $this->cable['id'], 'quantity_milli' => 5000]]])->assertCreated();
    expect(api('GET', "stock/reorders?company_id={$this->ekasi}")->json('data.buy'))->toBe([]);
});

it('asks the van holder to fill the van from the store', function (): void {
    api('PUT', "stock/items/{$this->cable['id']}/levels/{$this->van['id']}", ['min_milli' => 1000, 'max_milli' => 2000])->assertOk();
    $fill = api('GET', "stock/reorders?company_id={$this->ekasi}")->json('data');
    expect($fill['fill'])->toHaveCount(1)
        ->and($fill['fill'][0])->toMatchArray(['kind' => 'fill', 'place' => 'Van 1', 'on_hand_milli' => 0, 'suggested_milli' => 2000, 'in_store_milli' => 8000])
        ->and($fill['from_place']['name'])->toBe('Main store');
    Notification::assertSentTo($this->vanDriver, StockNews::class, fn (StockNews $n): bool => $n->sentence() === 'Fill Van 1: Cat6 cable, 305 m box running low');

    api('POST', 'stock/move', ['company_id' => $this->ekasi, 'from_location_id' => $this->store['id'], 'to_location_id' => $this->van['id'],
        'lines' => [['item_id' => $this->cable['id'], 'quantity_milli' => 2000]]])->assertCreated();
    expect(api('GET', "stock/reorders?company_id={$this->ekasi}")->json('data.fill'))->toBe([]);
});

it('turns a reorder into a purchase request, and the delivery goes into stock at the order price', function (): void {
    api('PUT', 'purchasing/settings', ['company_id' => $this->ekasi, 'approve_below_minor' => 10000000])->assertOk();
    api('POST', "stock/items/{$this->cable['id']}/adjust", ['location_id' => $this->store['id'], 'on_hand_milli' => 3000, 'reason' => 'Used for the hall'])->assertOk();
    $reorder = api('GET', "stock/reorders?company_id={$this->ekasi}")->json('data.buy.0');

    $made = api('POST', 'stock/reorders/request', ['company_id' => $this->ekasi, 'lines' => [['reorder_id' => $reorder['id'], 'quantity_milli' => 7000]]])->assertCreated()->json('data');
    expect($made)->toHaveCount(1)->and($made[0])->toMatchArray(['supplier' => 'Rectron', 'lines' => 1, 'status' => 'approved', 'total_minor' => 1260000]); // 7 × R1 800 (this company isn’t VAT registered)
    $request = api('GET', "purchasing/requests/{$made[0]['id']}")->assertOk()->json('data');
    expect($request['title'])->toBe('Restock: Cat6 cable, 305 m box')
        ->and($request['supplier']['name'])->toBe('Rectron')
        ->and($request['lines'][0])->toMatchArray(['description' => 'Cat6 cable, 305 m box (CAT6-305)', 'quantity_milli' => 7000, 'unit_price_minor' => 180000, 'stock_item_id' => $this->cable['id']]);
    expect(api('GET', "stock/reorders?company_id={$this->ekasi}")->json('data.requested.0'))->toMatchArray(['request_number' => $request['number'], 'state' => 'requested']);
    api('POST', 'stock/reorders/request', ['company_id' => $this->ekasi, 'lines' => [['reorder_id' => $reorder['id'], 'quantity_milli' => 7000]]])->assertStatus(409);

    // The buyer changes the price on the order; the delivery comes in at that price.
    $order = api('POST', "purchasing/requests/{$request['id']}/order")->assertCreated()->json('data');
    expect($order['lines'][0]['stock_item_id'])->toBe($this->cable['id']);
    $line = $order['lines'][0];
    api('PUT', "purchasing/orders/{$order['id']}", ['lines' => [[...array_intersect_key($line, array_flip(['description', 'quantity_milli', 'unit', 'stock_item_id'])), 'unit_price_minor' => 200000]]])->assertOk();
    $order = api('POST', "purchasing/orders/{$order['id']}/send", ['channel' => 'shared'])->assertOk()->json('data');
    api('POST', "purchasing/orders/{$order['id']}/receive", ['lines' => [['line_id' => $order['lines'][0]['id'], 'quantity_milli' => 7000]]])->assertCreated();

    $cable = api('GET', "stock/items/{$this->cable['id']}")->json('data');
    // (3 × R1 800 + 7 × R2 000) / 10 = R1 940 each.
    expect($cable)->toMatchArray(['on_hand_milli' => 10000, 'cost_minor' => 194000])
        ->and($cable['movements'][0])->toMatchArray(['kind' => 'received', 'quantity_milli' => 7000, 'location' => 'Main store', 'order_id' => $order['id'], 'reason' => 'Purchase order delivery']);
    expect(api('GET', "stock/reorders?company_id={$this->ekasi}")->json('data'))->toMatchArray(['buy' => [], 'requested' => []]);
});

it('lets a manager put a reorder off until the stock drops again', function (): void {
    api('POST', "stock/items/{$this->cable['id']}/adjust", ['location_id' => $this->store['id'], 'on_hand_milli' => 3000, 'reason' => 'Damaged'])->assertOk();
    $id = api('GET', "stock/reorders?company_id={$this->ekasi}")->json('data.buy.0.id');
    actAs($this->ws, $this->vanDriver);
    api('POST', "stock/reorders/{$id}/dismiss")->assertForbidden();
    api('POST', 'stock/reorders/request', ['company_id' => $this->ekasi, 'lines' => [['reorder_id' => $id, 'quantity_milli' => 1000]]])->assertForbidden();
    actAs($this->ws, $this->admin);
    api('POST', "stock/reorders/{$id}/dismiss")->assertNoContent();
    api('POST', "stock/items/{$this->cable['id']}/adjust", ['location_id' => $this->store['id'], 'on_hand_milli' => 2000, 'reason' => 'Damaged'])->assertOk();
    expect(api('GET', "stock/reorders?company_id={$this->ekasi}")->json('data.buy'))->toBe([]);
    // Back up, then down again: it opens afresh.
    api('POST', "stock/items/{$this->cable['id']}/adjust", ['location_id' => $this->store['id'], 'on_hand_milli' => 9000, 'reason' => 'Found'])->assertOk();
    api('POST', "stock/items/{$this->cable['id']}/adjust", ['location_id' => $this->store['id'], 'on_hand_milli' => 1000, 'reason' => 'Damaged'])->assertOk();
    expect(api('GET', "stock/reorders?company_id={$this->ekasi}")->json('data.buy'))->toHaveCount(1);
    expect($this->ws->within(fn () => DB::table('audit_events')->where('action', 'stock.reorder.dismissed')->count()))->toBe(1);
});

it('keeps reorders to the company', function (): void {
    api('POST', "stock/items/{$this->cable['id']}/adjust", ['location_id' => $this->store['id'], 'on_hand_milli' => 3000, 'reason' => 'Damaged'])->assertOk();
    $other = Workspace::create('Other Group', ['Other Co']);
    expect($other->within(fn () => DB::table('stock_reorders')->count()))->toBe(0);
    actAs($other, $other->owner);
    $id = $this->ws->within(fn () => DB::table('stock_reorders')->value('id'));
    $this->withHeader('Origin', 'http://'.$other->host())->postJson($other->url("stock/reorders/{$id}/dismiss"))->assertNotFound();
});
