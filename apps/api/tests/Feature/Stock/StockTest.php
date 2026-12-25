<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Tests\Support\Workspace;

/*
 * Sprint 40A (ADR-0112): items, places, receiving at average cost, moving,
 * correcting and counting, with the right people and only in their company.
 */

beforeEach(function (): void {
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->admin = $this->ws->addMember('company_admin', 'Ekasi iT Solutions');
    actAs($this->ws, $this->admin);
    $this->store = api('POST', 'stock/locations', ['company_id' => $this->ekasi, 'name' => 'Main store', 'kind' => 'store'])->assertCreated()->json('data');
    $this->van = api('POST', 'stock/locations', ['company_id' => $this->ekasi, 'name' => 'Van 1 (Sipho)', 'kind' => 'van'])->assertCreated()->json('data');
    $this->item = fn (array $over = []) => api('POST', 'stock/items', [...['company_id' => $this->ekasi, 'sku' => 'cat6-305', 'name' => 'Cat6 cable, 305 m box', 'unit' => 'box',
        'barcode' => '6001234567890', 'category' => 'Cabling', 'cost_minor' => 180000, 'reorder_level_milli' => 4000, 'reorder_to_milli' => 10000], ...$over])->assertCreated()->json('data');
});

it('adds items with unique codes and barcodes, and finds them by either', function (): void {
    $cable = ($this->item)();
    expect($cable)->toMatchArray(['sku' => 'CAT6-305', 'unit' => 'box', 'cost_minor' => 180000, 'on_hand_milli' => 0, 'low' => true]);

    api('POST', 'stock/items', ['company_id' => $this->ekasi, 'sku' => 'CAT6-305', 'name' => 'Duplicate'])->assertUnprocessable()->assertJsonPath('errors.sku.0', 'Another item already has this code.');
    api('POST', 'stock/items', ['company_id' => $this->ekasi, 'sku' => 'RJ45', 'name' => 'RJ45 plugs', 'barcode' => '6001234567890'])->assertUnprocessable()->assertJsonPath('errors.barcode.0', 'Another item already has this barcode.');

    expect(api('GET', "stock/lookup?company_id={$this->ekasi}&code=6001234567890")->json('data.id'))->toBe($cable['id'])
        ->and(api('GET', "stock/lookup?company_id={$this->ekasi}&code=cat6-305")->json('data.id'))->toBe($cable['id'])
        ->and(api('GET', "stock/lookup?company_id={$this->ekasi}&code=nothing")->json('data'))->toBeNull();

    // The cost moves with deliveries, never by hand.
    api('PATCH', "stock/items/{$cable['id']}", ['cost_minor' => 1, 'name' => 'Cat6 UTP cable, 305 m box'])->assertOk()->assertJsonPath('data.cost_minor', 180000)->assertJsonPath('data.name', 'Cat6 UTP cable, 305 m box');
});

it('receives stock at an average cost and values what is on hand', function (): void {
    $cable = ($this->item)(['cost_minor' => 0]);
    api('POST', 'stock/receive', ['company_id' => $this->ekasi, 'location_id' => $this->store['id'], 'lines' => [['item_id' => $cable['id'], 'quantity_milli' => 10000, 'unit_cost_minor' => 180000]]])
        ->assertCreated()->assertJsonPath('data.value_minor', 1800000);
    api('POST', 'stock/receive', ['company_id' => $this->ekasi, 'location_id' => $this->store['id'], 'lines' => [['item_id' => $cable['id'], 'quantity_milli' => 5000, 'unit_cost_minor' => 210000]]])->assertCreated();

    // (10 × R1 800 + 5 × R2 100) / 15 = R1 900 each.
    $show = api('GET', "stock/items/{$cable['id']}")->assertOk()->json('data');
    expect($show)->toMatchArray(['cost_minor' => 190000, 'on_hand_milli' => 15000, 'value_minor' => 2850000, 'low' => false])
        ->and($show['movements'][0])->toMatchArray(['kind' => 'received', 'quantity_milli' => 5000, 'value_minor' => 1050000, 'on_hand_after_milli' => 15000, 'location' => 'Main store']);

    $list = api('GET', "stock/items?company_id={$this->ekasi}")->assertOk();
    expect($list->json('summary'))->toMatchArray(['items' => 1, 'value_minor' => 2850000, 'low' => 0]);
});

it('moves stock to a van, flags a van below its own float, and lists each place', function (): void {
    $cable = ($this->item)();
    api('POST', 'stock/receive', ['company_id' => $this->ekasi, 'location_id' => $this->store['id'], 'lines' => [['item_id' => $cable['id'], 'quantity_milli' => 12000]]])->assertCreated();
    api('PUT', "stock/items/{$cable['id']}/levels/{$this->van['id']}", ['min_milli' => 2000, 'max_milli' => 4000])->assertOk();
    api('POST', 'stock/move', ['company_id' => $this->ekasi, 'from_location_id' => $this->store['id'], 'to_location_id' => $this->van['id'],
        'lines' => [['item_id' => $cable['id'], 'quantity_milli' => 2000]]])->assertCreated();

    $show = api('GET', "stock/items/{$cable['id']}")->json('data');
    $van = collect($show['places'])->firstWhere('name', 'Van 1 (Sipho)');
    expect($show['on_hand_milli'])->toBe(12000)
        ->and($van)->toMatchArray(['on_hand_milli' => 2000, 'min_milli' => 2000, 'max_milli' => 4000, 'low' => true])
        ->and($show['low'])->toBeTrue()
        ->and(collect($show['movements'])->pluck('kind')->take(2)->all())->toEqualCanonicalizing(['moved_in', 'moved_out']);

    $places = collect(api('GET', "stock/locations?company_id={$this->ekasi}")->json('data'))->keyBy('name');
    expect($places['Van 1 (Sipho)'])->toMatchArray(['kind' => 'van', 'lines' => 1, 'low' => 1, 'value_minor' => 360000])
        ->and(api('GET', "stock/items?company_id={$this->ekasi}&location_id={$this->van['id']}")->json('data.0.here_milli'))->toBe(2000);

    api('POST', 'stock/move', ['company_id' => $this->ekasi, 'from_location_id' => $this->van['id'], 'to_location_id' => $this->van['id'],
        'lines' => [['item_id' => $cable['id'], 'quantity_milli' => 1000]]])->assertUnprocessable();
    // A place holding stock can't be put away.
    api('PATCH', "stock/locations/{$this->van['id']}", ['archived' => true])->assertUnprocessable()->assertJsonPath('title', 'Still holds stock');
});

it('counts a place and records each difference at cost', function (): void {
    $cable = ($this->item)();
    $plugs = ($this->item)(['sku' => 'RJ45-100', 'name' => 'RJ45 plugs, bag of 100', 'barcode' => null, 'cost_minor' => 9500]);
    api('POST', 'stock/receive', ['company_id' => $this->ekasi, 'location_id' => $this->store['id'], 'lines' => [
        ['item_id' => $cable['id'], 'quantity_milli' => 6000], ['item_id' => $plugs['id'], 'quantity_milli' => 20000]]])->assertCreated();

    $count = api('POST', 'stock/counts', ['company_id' => $this->ekasi, 'location_id' => $this->store['id'], 'lines' => [
        ['item_id' => $cable['id'], 'counted_milli' => 6000], ['item_id' => $plugs['id'], 'counted_milli' => 18000]]])->assertCreated()->json('data');
    expect($count)->toMatchArray(['counted' => 2, 'value_minor' => -19000])
        ->and($count['differences'])->toHaveCount(1)
        ->and($count['differences'][0])->toMatchArray(['name' => 'RJ45 plugs, bag of 100', 'was_milli' => 20000, 'counted_milli' => 18000, 'difference_milli' => -2000]);
    expect(collect(api('GET', "stock/items/{$cable['id']}")->json('data.places'))->firstWhere('name', 'Main store')['counted_at'])->not->toBeNull();
});

it('corrects stock only with a reason and the right to correct', function (): void {
    $cable = ($this->item)();
    api('POST', 'stock/receive', ['company_id' => $this->ekasi, 'location_id' => $this->store['id'], 'lines' => [['item_id' => $cable['id'], 'quantity_milli' => 5000]]])->assertCreated();
    api('POST', "stock/items/{$cable['id']}/adjust", ['location_id' => $this->store['id'], 'on_hand_milli' => 4000])->assertUnprocessable();
    api('POST', "stock/items/{$cable['id']}/adjust", ['location_id' => $this->store['id'], 'on_hand_milli' => 4000, 'reason' => 'Box crushed in the bakkie'])
        ->assertOk()->assertJsonPath('data.on_hand_milli', 4000)->assertJsonPath('data.movements.0.reason', 'Box crushed in the bakkie');

    $staff = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    actAs($this->ws, $staff);
    api('GET', "stock/items/{$cable['id']}")->assertOk()->assertJsonPath('data.can_manage', false);
    api('POST', "stock/items/{$cable['id']}/adjust", ['location_id' => $this->store['id'], 'on_hand_milli' => 9000, 'reason' => 'Found some'])->assertForbidden();
    api('POST', 'stock/receive', ['company_id' => $this->ekasi, 'location_id' => $this->store['id'], 'lines' => [['item_id' => $cable['id'], 'quantity_milli' => 1000]]])->assertForbidden();
    api('POST', 'stock/items', ['company_id' => $this->ekasi, 'sku' => 'X1', 'name' => 'Not allowed'])->assertForbidden();

    $actions = $this->ws->within(fn () => DB::table('audit_events')->pluck('action')->all());
    expect($actions)->toContain('stock.item.created', 'stock.location.created', 'stock.received', 'stock.adjusted');
});

it('keeps stock to its company and group', function (): void {
    $cable = ($this->item)();
    $julocode = $this->ws->addMember('company_admin', 'Julocode');
    actAs($this->ws, $julocode);
    api('GET', "stock/items?company_id={$this->ekasi}")->assertForbidden();
    api('GET', "stock/items/{$cable['id']}")->assertNotFound();
    api('POST', 'stock/receive', ['company_id' => $this->ws->companyId('Julocode'), 'location_id' => $this->store['id'], 'lines' => [['item_id' => $cable['id'], 'quantity_milli' => 1000]]])->assertUnprocessable();

    $other = Workspace::create('Other Group', ['Other Co']);
    expect($other->within(fn () => DB::table('stock_items')->count()))->toBe(0)
        ->and($other->within(fn () => DB::table('stock_movements')->count()))->toBe(0);
    actAs($other, $other->owner);
    $this->withHeader('Origin', 'http://'.$other->host())->getJson($other->url("stock/items/{$cable['id']}"))->assertNotFound();
});
