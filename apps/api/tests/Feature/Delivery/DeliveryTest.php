<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\Workspace;

/*
 * Sprint 28B (ADR-0071): stops on loads, the dispatch board (drag to a driver,
 * route order), and the driver's run with proof: photo, signature, one-time
 * code; offline proof counted once; the load is done when its stops are.
 */
beforeEach(function (): void {
    Notification::fake();
    Storage::fake('local');
    Carbon::setTestNow(Carbon::parse('2027-03-03 07:00', 'Africa/Johannesburg'));
    $this->ws = Workspace::create('Gatsheni Holdings', ['Gatsheni Logistics', 'Ekasi iT Solutions']);
    $this->origin = 'http://'.$this->ws->host();
    $this->co = $this->ws->companyId('Gatsheni Logistics');
    $this->owner = $this->ws->addMember('company_owner', 'Gatsheni Logistics');
    $this->dispatcher = $this->ws->addMember('supervisor', 'Gatsheni Logistics');
    $this->driver = $this->ws->addMember('staff', 'Gatsheni Logistics');
    $this->driver2 = $this->ws->addMember('staff', 'Gatsheni Logistics');
    $this->other = $this->ws->addMember('supervisor', 'Ekasi iT Solutions');
    actAs($this->ws, $this->owner);
    api('PUT', "companies/{$this->co}/modules/delivery", ['on' => true])->assertOk();
    actAs($this->ws, $this->dispatcher);
    $this->load = api('POST', 'jobs', ['company_id' => $this->co, 'title' => 'Pallets: Pinetown to Umhlanga'])->json('data.id');
    $this->load2 = api('POST', 'jobs', ['company_id' => $this->co, 'title' => 'Fridge to Mrs Khumalo'])->json('data.id');
});

afterEach(fn () => Carbon::setTestNow());

function deliveryPost(string $path, array $data): TestResponse
{
    return test()->post(test()->ws->url($path), $data, ['Origin' => test()->origin, 'Accept' => 'application/json']);
}

function stopsFor(string $job): array
{
    return [
        api('POST', "jobs/{$job}/stops", ['kind' => 'collect', 'address' => '8 Old Main Road, Pinetown, 3610', 'place' => 'Pinetown Depot', 'run_date' => '2027-03-03'])->assertCreated()->json('data'),
        api('POST', "jobs/{$job}/stops", ['kind' => 'deliver', 'address' => '1 Lighthouse Road, Umhlanga, 4319', 'contact_name' => 'Zodwa Khumalo',
            'contact_phone' => '073 555 0101', 'window_from' => '2027-03-03 10:00', 'window_to' => '2027-03-03 12:00', 'run_date' => '2027-03-03'])->assertCreated()->json('data'),
    ];
}

it('plans stops on a load, drags them to a driver and puts the run in route order', function (): void {
    [$collect, $deliver] = stopsFor($this->load);
    expect($deliver)->toMatchArray(['kind' => 'deliver', 'contact_phone' => '+27735550101', 'status' => 'pending'])->and($deliver['code'])->toMatch('/^\d{4}$/');
    $other = api('POST', "jobs/{$this->load2}/stops", ['kind' => 'deliver', 'address' => '22 Ridge Road, Pinetown, 3610', 'window_from' => '2027-03-03 08:00', 'run_date' => '2027-03-03'])->json('data');

    $board = api('GET', "delivery/board?company_id={$this->co}&date=2027-03-03")->assertOk()->json('data');
    expect($board['unassigned'])->toHaveCount(3)->and(array_column($board['drivers'], 'id'))->toContain($this->driver->id);

    // Dropped on the driver in the "wrong" order: delivery first.
    api('POST', "stops/{$deliver['id']}/move", ['driver_id' => $this->driver->id, 'index' => 0])->assertOk();
    api('POST', "stops/{$collect['id']}/move", ['driver_id' => $this->driver->id, 'index' => 1])->assertOk();
    $board = api('POST', "stops/{$other['id']}/move", ['driver_id' => $this->driver->id, 'index' => 2])->assertOk()->json('data');
    $col = collect($board['drivers'])->firstWhere('id', $this->driver->id);
    expect(array_column($col['stops'], 'id'))->toBe([$deliver['id'], $collect['id'], $other['id']])->and($board['unassigned'])->toBe([]);

    // Route order: the 08:00 window first, then the 10:00 window, but never a delivery before its collection.
    $board = api('POST', 'delivery/runs/order', ['company_id' => $this->co, 'driver_id' => $this->driver->id, 'date' => '2027-03-03'])->assertOk()->json('data');
    $col = collect($board['drivers'])->firstWhere('id', $this->driver->id);
    expect(array_column($col['stops'], 'id'))->toBe([$other['id'], $collect['id'], $deliver['id']]);
    api('POST', "stops/{$collect['id']}/move", ['driver_id' => $this->other->id, 'index' => 0])->assertUnprocessable();
});

it('lets the driver collect and deliver with a photo, a signature and the receiver’s code; the load is then done', function (): void {
    actAs($this->ws, $this->owner);
    api('PUT', "companies/{$this->co}/modules/delivery/settings", ['values' => ['proof_photo' => true, 'proof_signature' => true, 'proof_code' => true]])->assertOk();
    actAs($this->ws, $this->dispatcher);
    [$collect, $deliver] = stopsFor($this->load);
    api('POST', "stops/{$collect['id']}/move", ['driver_id' => $this->driver->id, 'index' => 0]);
    api('POST', "stops/{$deliver['id']}/move", ['driver_id' => $this->driver->id, 'index' => 1]);

    actAs($this->ws, $this->driver);
    $run = api('GET', 'delivery/my-run?date=2027-03-03')->assertOk()->json('data');
    expect(array_column($run['stops'], 'kind'))->toBe(['collect', 'deliver'])->and($run['stops'][1]['code'])->toBeNull()
        ->and($run['rules'][$this->co])->toBe(['photo' => true, 'signature' => true, 'code' => true]);
    api('POST', "stops/{$collect['id']}/arrive")->assertOk()->assertJsonPath('data.status', 'arrived');
    api('POST', "stops/{$collect['id']}/done", [])->assertUnprocessable()->assertJsonPath('errors.photos.0', 'Take a photo of the load.');
    deliveryPost("stops/{$collect['id']}/done", ['photos' => [UploadedFile::fake()->image('pallets.jpg')]])->assertOk()->assertJsonPath('data.status', 'done');

    $sig = 'M10 60 L40 30 L70 80 L110 40';
    deliveryPost("stops/{$deliver['id']}/done", ['photos' => [UploadedFile::fake()->image('door.jpg')], 'signature' => $sig])->assertUnprocessable()
        ->assertJsonPath('errors.signature.0', 'Ask the receiver to sign and type their name.');
    deliveryPost("stops/{$deliver['id']}/done", ['photos' => [UploadedFile::fake()->image('door.jpg')], 'signature' => '<script>', 'signed_by' => 'Zodwa'])->assertUnprocessable();
    deliveryPost("stops/{$deliver['id']}/done", ['photos' => [UploadedFile::fake()->image('door.jpg')], 'signature' => $sig, 'signed_by' => 'Zodwa', 'code' => $deliver['code'] === '0000' ? '1111' : '0000'])
        ->assertUnprocessable()->assertJsonPath('errors.code.0', 'That code doesn’t match. Ask the receiver for the 4-digit code on their tracking message.');
    $ref = '0193f3b2-0000-7000-8000-0000000000d1';
    $body = ['client_ref' => $ref, 'photos' => [UploadedFile::fake()->image('door.jpg')], 'signature' => $sig, 'signed_by' => 'Zodwa Khumalo', 'code' => $deliver['code'], 'lat' => -29.7271, 'lng' => 31.0846];
    $done = deliveryPost("stops/{$deliver['id']}/done", $body)->assertOk()->json('data');
    expect($done['proof'])->toMatchArray(['signed_by' => 'Zodwa Khumalo', 'code_ok' => true, 'where' => ['lat' => -29.7271, 'lng' => 31.0846]])
        ->and($done['proof']['signature'])->toStartWith('data:image/svg+xml;base64,');
    $this->get($done['proof']['photos'][0])->assertOk();
    // The phone sent it again after losing the answer: counted once.
    deliveryPost("stops/{$deliver['id']}/done", $body)->assertOk()->assertJsonPath('data.id', $deliver['id']);

    actAs($this->ws, $this->dispatcher);
    expect(api('GET', "jobs/{$this->load}")->json('data.status'))->toBe('done');
    $stops = api('GET', "jobs/{$this->load}/stops")->json('data.stops');
    expect(array_column($stops, 'status'))->toBe(['done', 'done']);
});

it('records a stop that couldn’t be done, with a reason', function (): void {
    [, $deliver] = stopsFor($this->load);
    api('POST', "stops/{$deliver['id']}/move", ['driver_id' => $this->driver->id, 'index' => 0]);
    actAs($this->ws, $this->driver);
    api('POST', "stops/{$deliver['id']}/failed", ['reason' => 'x'])->assertUnprocessable();
    api('POST', "stops/{$deliver['id']}/failed", ['reason' => 'Gate locked, nobody answered'])->assertOk()->assertJsonPath('data.proof.failed_reason', 'Gate locked, nobody answered');
    actAs($this->ws, $this->dispatcher);
    expect(api('GET', "jobs/{$this->load}")->json('data.status'))->not->toBe('done');
});

it('keeps stops to their driver, their company and their workspace', function (): void {
    [$collect] = stopsFor($this->load);
    api('POST', "stops/{$collect['id']}/move", ['driver_id' => $this->driver->id, 'index' => 0]);

    actAs($this->ws, $this->driver2);
    expect(api('GET', 'delivery/my-run?date=2027-03-03')->json('data.stops'))->toBe([]);
    api('POST', "stops/{$collect['id']}/arrive")->assertNotFound();
    api('GET', "delivery/board?company_id={$this->co}")->assertForbidden();
    api('POST', "jobs/{$this->load}/stops", ['kind' => 'collect', 'address' => '8 Old Main Road, Pinetown'])->assertForbidden();

    actAs($this->ws, $this->other);
    api('GET', "delivery/board?company_id={$this->co}")->assertForbidden();
    actAs($this->ws, $this->ws->owner);
    api('PUT', 'companies/'.$this->ws->companyId('Ekasi iT Solutions').'/modules/delivery', ['on' => true])->assertOk();
    actAs($this->ws, $this->other);
    api('GET', "jobs/{$this->load}/stops")->assertNotFound();
    api('PATCH', "stops/{$collect['id']}", ['address' => '1 Somewhere Else, Durban'])->assertNotFound();

    $otherWs = Workspace::create('Other Group', ['Other Co']);
    $otherWs->within(fn () => expect(DB::table('delivery_stops')->count())->toBe(0));
});

it('switches Deliveries on when a company sets up from the logistics pack', function (): void {
    actAs($this->ws, $this->ws->owner);
    $it = $this->ws->companyId('Ekasi iT Solutions');
    expect(api('GET', 'me')->json('data.modules_off')[$it])->toContain('delivery');
    $done = api('POST', 'setup/apply', ['company_id' => $it, 'pack' => 'logistics', 'wording' => false, 'job_types' => [], 'workflows' => [], 'routing_words' => []])->assertOk()->json('data');
    expect(collect($done)->where('part', 'module')->pluck('text')->all())->toContain('Deliveries switched on.');
});
