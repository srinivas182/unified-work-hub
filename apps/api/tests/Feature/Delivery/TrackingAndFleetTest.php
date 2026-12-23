<?php

declare(strict_types=1);

use App\Modules\Delivery\Notifications\FleetPaperDue;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Workspace;

/*
 * Sprint 28B-2 (ADR-0072): the receiver's tracking link (stops ahead, an
 * estimate from the driver's pace, their code, then the proof), and fleet
 * paperwork reminders to dispatchers and the driver.
 */
beforeEach(function (): void {
    Notification::fake();
    Storage::fake('local');
    Carbon::setTestNow(Carbon::parse('2027-03-03 08:00', 'Africa/Johannesburg'));
    $this->ws = Workspace::create('Gatsheni Holdings', ['Gatsheni Logistics', 'Ekasi iT Solutions']);
    $this->origin = 'http://'.$this->ws->host();
    $this->co = $this->ws->companyId('Gatsheni Logistics');
    $this->owner = $this->ws->addMember('company_owner', 'Gatsheni Logistics');
    $this->dispatcher = $this->ws->addMember('supervisor', 'Gatsheni Logistics');
    $this->driver = $this->ws->addMember('staff', 'Gatsheni Logistics');
    $this->other = $this->ws->addMember('supervisor', 'Ekasi iT Solutions');
    actAs($this->ws, $this->owner);
    api('PUT', "companies/{$this->co}/modules/delivery", ['on' => true])->assertOk();
    api('PUT', "companies/{$this->co}/modules/delivery/settings", ['values' => ['proof_photo' => false, 'proof_signature' => false, 'proof_code' => false]])->assertOk();
    actAs($this->ws, $this->dispatcher);
});

afterEach(fn () => Carbon::setTestNow());

it('sends the receiver a tracking link with their code, shows stops ahead and an estimate, then the proof', function (): void {
    $ids = [];
    foreach (['A', 'B', 'C'] as $i => $n) {
        $job = api('POST', 'jobs', ['company_id' => $this->co, 'title' => "Load {$n}"])->json('data.id');
        $ids[] = api('POST', "jobs/{$job}/stops", ['kind' => 'deliver', 'address' => "{$n} Main Road, Durban", 'contact_phone' => '073 555 010'.$i,
            'window_from' => '2027-03-03 09:00', 'window_to' => '2027-03-03 12:00', 'run_date' => '2027-03-03', 'driver_id' => $this->driver->id])->json('data');
    }
    $link = api('POST', "stops/{$ids[2]['id']}/tracking")->assertOk()->json('data');
    expect($link['message'])->toContain('planned for Wed 3 Mar, 09:00–12:00')->toContain('/t/')->toContain("Your code for the driver: {$ids[2]['code']}.")
        ->and($link['whatsapp'])->toStartWith('https://wa.me/27735550102?text=');
    $token = basename(explode(' ', $link['url'])[0]);

    $page = api('GET', "track-links/{$token}")->assertOk()->json('data');
    expect($page)->toMatchArray(['what' => 'Load C', 'status' => 'pending', 'window' => '09:00–12:00', 'ahead' => 2, 'eta' => null, 'code' => $ids[2]['code']])
        ->and($page['driver'])->toBe(explode(' ', $this->driver->name)[0]);

    // The run has started: two stops 40 minutes apart, so about 40 minutes for the next one.
    actAs($this->ws, $this->driver);
    api('POST', "stops/{$ids[0]['id']}/done")->assertOk();
    Carbon::setTestNow(Carbon::parse('2027-03-03 08:40', 'Africa/Johannesburg'));
    api('POST', "stops/{$ids[1]['id']}/done")->assertOk();
    $page = api('GET', "track-links/{$token}")->json('data');
    expect($page['ahead'])->toBe(0)->and(Carbon::now()->diffInMinutes(Carbon::parse($page['eta'])))->toEqual(40.0);

    $this->post($this->ws->url("stops/{$ids[2]['id']}/done"), ['signed_by' => 'Zodwa', 'signature' => 'M1 1 L9 9', 'photos' => [UploadedFile::fake()->image('door.jpg')]],
        ['Origin' => 'http://'.$this->ws->host(), 'Accept' => 'application/json'])->assertOk();
    $page = api('GET', "track-links/{$token}")->json('data');
    expect($page['status'])->toBe('done')->and($page['code'])->toBeNull()->and($page['delivered']['signed_by'])->toBe('Zodwa')->and($page['delivered']['photo'])->toContain('signature=');

    api('GET', 'track-links/'.str_repeat('x', 48))->assertNotFound();
    actAs($this->ws, $this->dispatcher);
    $collect = api('POST', 'jobs/'.$ids[0]['job_id'].'/stops', ['kind' => 'collect', 'address' => '8 Old Main Road, Pinetown'])->json('data');
    api('POST', "stops/{$collect['id']}/tracking")->assertUnprocessable();
});

it('keeps vehicle and driver papers and reminds dispatchers and the driver before they run out', function (): void {
    $fleet = api('POST', "companies/{$this->co}/fleet/vehicles", ['registration' => 'nd 123-456', 'description' => 'Isuzu NPR 400', 'driver_id' => $this->driver->id,
        'disc_expires_on' => '2027-04-02', 'service_due_on' => '2027-03-01', 'roadworthy_expires_on' => '2028-01-31'])->assertCreated()->json('data');
    $v = $fleet['vehicles'][0];
    expect($v['registration'])->toBe('ND 123-456')->and(array_column($v['dates'], 'state', 'field'))
        ->toBe(['disc_expires_on' => 'soon', 'service_due_on' => 'overdue', 'roadworthy_expires_on' => 'ok']);
    api('POST', "companies/{$this->co}/fleet/vehicles", ['registration' => 'ND 123-456'])->assertUnprocessable();
    $fleet = api('PUT', "companies/{$this->co}/fleet/drivers/{$this->driver->id}", ['licence_expires_on' => '2030-01-01', 'licence_code' => 'c1', 'prdp_expires_on' => '2027-04-14'])->assertOk()->json('data');
    $d = collect($fleet['drivers'])->firstWhere('id', $this->driver->id);
    expect($d['licence_code'])->toBe('C1')->and(array_column($d['dates'], 'state', 'field'))->toBe(['licence_expires_on' => 'ok', 'prdp_expires_on' => 'soon']);

    // Disc 30 days ahead today; PrDP 42 days ahead today: both sent once, the PrDP to the driver too.
    Artisan::call('delivery:fleet-reminders');
    Artisan::call('delivery:fleet-reminders');
    Notification::assertSentTo($this->dispatcher, FleetPaperDue::class, fn (FleetPaperDue $n): bool => $n->what === 'Licence disc' && str_contains($n->sentence(), 'ND 123-456 (Isuzu NPR 400) expires in 30 days'));
    Notification::assertSentTo($this->driver, FleetPaperDue::class, fn (FleetPaperDue $n): bool => $n->what === 'PrDP' && $n->days === 42);
    Notification::assertNotSentTo($this->driver, FleetPaperDue::class, fn (FleetPaperDue $n): bool => $n->what === 'Licence disc');
    Notification::assertSentToTimes($this->dispatcher, FleetPaperDue::class, 2);
});

it('keeps the fleet and tracking to dispatchers of the company', function (): void {
    $job = api('POST', 'jobs', ['company_id' => $this->co, 'title' => 'Load'])->json('data.id');
    $stop = api('POST', "jobs/{$job}/stops", ['kind' => 'deliver', 'address' => '1 Main Road, Durban', 'driver_id' => $this->driver->id])->json('data');
    actAs($this->ws, $this->driver);
    api('GET', "companies/{$this->co}/fleet")->assertForbidden();
    api('POST', "stops/{$stop['id']}/tracking")->assertForbidden();
    actAs($this->ws, $this->other);
    api('GET', "companies/{$this->co}/fleet")->assertForbidden();
    api('PUT', "companies/{$this->co}/fleet/drivers/{$this->driver->id}", ['prdp_expires_on' => '2027-04-14'])->assertForbidden();
    $otherWs = Workspace::create('Other Group', ['Other Co']);
    $otherWs->within(fn () => expect(DB::table('delivery_vehicles')->count() + DB::table('delivery_driver_papers')->count())->toBe(0));
});
