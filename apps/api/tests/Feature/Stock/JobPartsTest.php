<?php

declare(strict_types=1);

use App\Modules\Stock\Notifications\StockNews;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Support\Workspace;

/*
 * Sprint 40C (ADR-0114). Done when: using parts on a job reduces stock and
 * triggers a reorder at the right level. Parts come off the technician's
 * van, cost the job at average cost, can be given back, and a phone sending
 * the same parts twice (it was offline) takes them off once.
 */

beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->admin = $this->ws->addMember('company_admin', 'Ekasi iT Solutions');
    $this->sipho = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    actAs($this->ws, $this->admin);
    $this->store = api('POST', 'stock/locations', ['company_id' => $this->ekasi, 'name' => 'Main store', 'kind' => 'store'])->assertCreated()->json('data');
    $this->van = api('POST', 'stock/locations', ['company_id' => $this->ekasi, 'name' => 'Van 1', 'kind' => 'van', 'holder_id' => $this->sipho->id])->assertCreated()->json('data');
    $this->cable = api('POST', 'stock/items', ['company_id' => $this->ekasi, 'sku' => 'CAT6-305', 'name' => 'Cat6 cable, 305 m box', 'unit' => 'box',
        'cost_minor' => 180000, 'reorder_level_milli' => 4000, 'reorder_to_milli' => 10000])->assertCreated()->json('data');
    api('POST', 'stock/receive', ['company_id' => $this->ekasi, 'location_id' => $this->store['id'], 'lines' => [['item_id' => $this->cable['id'], 'quantity_milli' => 3000]]])->assertCreated();
    api('POST', 'stock/receive', ['company_id' => $this->ekasi, 'location_id' => $this->van['id'], 'lines' => [['item_id' => $this->cable['id'], 'quantity_milli' => 3000]]])->assertCreated();
    api('PUT', "stock/items/{$this->cable['id']}/levels/{$this->van['id']}", ['min_milli' => 1000, 'max_milli' => 3000])->assertOk();
    $this->job = api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Orlando Clinic network'])->assertCreated()->json('data');
    Notification::fake(); // only what the job does counts below
});

it('takes parts used on a job off the technician’s van, costs the job, and reorders at the right level', function (): void {
    actAs($this->ws, $this->sipho);
    $before = api('GET', "stock/jobs/{$this->job['id']}/parts")->assertOk()->json('data');
    expect($before)->toMatchArray(['lines' => [], 'total_minor' => 0, 'can_use' => true])->and($before['my_place']['name'])->toBe('Van 1');

    $after = api('POST', "stock/jobs/{$this->job['id']}/parts", ['lines' => [['item_id' => $this->cable['id'], 'quantity_milli' => 2000]]])->assertCreated()->json('data');
    expect($after['lines'][0])->toMatchArray(['name' => 'Cat6 cable, 305 m box', 'used_milli' => 2000, 'value_minor' => 360000])
        ->and($after['total_minor'])->toBe(360000);

    actAs($this->ws, $this->admin);
    $cable = api('GET', "stock/items/{$this->cable['id']}")->json('data');
    expect(collect($cable['places'])->firstWhere('name', 'Van 1'))->toMatchArray(['on_hand_milli' => 1000, 'low' => true])
        ->and($cable['on_hand_milli'])->toBe(4000)
        ->and($cable['movements'][0])->toMatchArray(['kind' => 'used', 'quantity_milli' => -2000, 'job_id' => $this->job['id'], 'location' => 'Van 1']);

    // The right level: the van is at its float of 1 (fill to 3: take 2), and the company is at 4 (order up to 10: buy 6).
    $reorders = api('GET', "stock/reorders?company_id={$this->ekasi}")->json('data');
    expect($reorders['fill'][0])->toMatchArray(['place' => 'Van 1', 'on_hand_milli' => 1000, 'suggested_milli' => 2000])
        ->and($reorders['buy'][0])->toMatchArray(['place' => null, 'on_hand_milli' => 4000, 'suggested_milli' => 6000]);
    Notification::assertSentTo($this->sipho, StockNews::class, fn (StockNews $n): bool => $n->kind === 'fill');
    Notification::assertSentTo($this->admin, StockNews::class, fn (StockNews $n): bool => $n->kind === 'buy');

    // The job's cost includes the parts.
    $cost = api('GET', "time/jobs/{$this->job['id']}/cost")->assertOk()->json('data');
    expect($cost['parts']['minor'])->toBe(360000)->and($cost['total_minor'])->toBe(360000);
});

it('takes parts off once when a phone sends them twice', function (): void {
    actAs($this->ws, $this->sipho);
    $ref = (string) Str::uuid7();
    api('POST', "stock/jobs/{$this->job['id']}/parts", ['client_ref' => $ref, 'lines' => [['item_id' => $this->cable['id'], 'quantity_milli' => 1000]]])->assertCreated();
    api('POST', "stock/jobs/{$this->job['id']}/parts", ['client_ref' => $ref, 'lines' => [['item_id' => $this->cable['id'], 'quantity_milli' => 1000]]])->assertCreated()
        ->assertJsonPath('data.lines.0.used_milli', 1000);
    expect($this->ws->within(fn () => DB::table('stock_movements')->where('kind', 'used')->count()))->toBe(1);
});

it('gives back what the job didn’t use, but never more than it used', function (): void {
    actAs($this->ws, $this->sipho);
    api('POST', "stock/jobs/{$this->job['id']}/parts", ['lines' => [['item_id' => $this->cable['id'], 'quantity_milli' => 2000]]])->assertCreated();
    api('POST', "stock/jobs/{$this->job['id']}/parts/return", ['lines' => [['item_id' => $this->cable['id'], 'quantity_milli' => 3000]]])
        ->assertUnprocessable()->assertJsonPath('detail', 'Only 2 box of Cat6 cable, 305 m box was used on this job.');
    $back = api('POST', "stock/jobs/{$this->job['id']}/parts/return", ['lines' => [['item_id' => $this->cable['id'], 'quantity_milli' => 1000]]])->assertCreated()->json('data');
    expect($back['lines'][0])->toMatchArray(['used_milli' => 1000, 'value_minor' => 180000]);
    expect($this->ws->within(fn () => DB::table('stock_levels')->where('location_id', $this->van['id'])->value('on_hand_milli')))->toBe(2000);
});

it('lets only people who use parts take them, and only for jobs they can see in their company', function (): void {
    $finance = $this->ws->addMember('finance', 'Ekasi iT Solutions');
    actAs($this->ws, $finance);
    api('POST', "stock/jobs/{$this->job['id']}/parts", ['lines' => [['item_id' => $this->cable['id'], 'quantity_milli' => 1000]]])->assertForbidden();

    $other = Workspace::create('Other Group', ['Other Co']);
    actAs($other, $other->owner);
    $this->withHeader('Origin', 'http://'.$other->host())->postJson($other->url("stock/jobs/{$this->job['id']}/parts"), ['lines' => [['item_id' => $this->cable['id'], 'quantity_milli' => 1000]]])->assertNotFound();
    expect($this->ws->within(fn () => DB::table('stock_movements')->where('kind', 'used')->count()))->toBe(0);
});
