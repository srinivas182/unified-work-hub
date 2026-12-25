<?php

declare(strict_types=1);

use App\Modules\Assets\Notifications\PapersNews;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Support\Workspace;

/*
 * Sprint 41B (ADR-0116): vehicles with their papers (renewal job a month out,
 * reminders after), a trip logbook that moves the odometer so services by
 * kilometre make their own jobs, and delivery vans brought over.
 */

beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    Carbon::setTestNow(Carbon::parse('2027-01-20 09:00', 'Africa/Johannesburg'));
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->admin = $this->ws->addMember('company_admin', 'Ekasi iT Solutions');
    $this->thabo = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    actAs($this->ws, $this->admin);
});

afterEach(fn () => Carbon::setTestNow());

function bakkie(array $more = []): array
{
    return api('POST', 'assets', ['company_id' => test()->ekasi, 'name' => 'Toyota Hilux', 'kind' => 'vehicle', 'registration' => 'hz 45 kl gp', 'vin' => 'ahtfr22g706012345',
        'year' => 2022, 'meter_unit' => 'km', 'meter_reading' => 84_200, 'holder_id' => test()->thabo->id, ...$more])->assertCreated()->json('data');
}

it('keeps vehicle papers and makes the renewal job a month before, once, then reminds', function (): void {
    $v = bakkie(['disc_expires_on' => '2027-03-31', 'roadworthy_expires_on' => '2027-02-15', 'insurance_expires_on' => '2027-09-01', 'insurer' => 'Santam']);
    expect($v)->toMatchArray(['registration' => 'HZ 45 KL GP', 'vin' => 'AHTFR22G706012345', 'insurer' => 'Santam'])
        ->and(array_column($v['papers'], 'state', 'label'))->toBe(['Licence disc' => 'ok', 'Roadworthy' => 'due', 'Insurance' => 'ok']);
    // The roadworthy is 26 days away: its renewal job was made with the vehicle, for the driver.
    $jobs = $this->ws->within(fn () => DB::table('work_jobs')->pluck('title', 'owner_id')->all());
    expect($jobs)->toBe([$this->thabo->id => 'Renew Roadworthy: Toyota Hilux']);
    api('POST', 'assets', ['company_id' => $this->ekasi, 'name' => 'Other', 'kind' => 'vehicle', 'registration' => 'HZ 45 KL GP'])
        ->assertUnprocessable()->assertJsonPath('errors.registration.0', 'Already in use.');

    // A week before the roadworthy: the driver and the admin hear; renewing with a new date stops it.
    Carbon::setTestNow(Carbon::parse('2027-02-08 06:50', 'Africa/Johannesburg'));
    Artisan::call('assets:due');
    Notification::assertSentTo([$this->thabo, $this->admin], PapersNews::class,
        fn ($n) => $n->sentence() === 'Roadworthy runs out in 7 days: Toyota Hilux (HZ 45 KL GP)');
    api('PATCH', "assets/{$v['id']}", ['roadworthy_expires_on' => '2028-02-15'])->assertOk();
    $state = api('GET', "assets/{$v['id']}")->json('data.papers.1');
    expect($state)->toMatchArray(['label' => 'Roadworthy', 'state' => 'ok']);

    // The morning a month before the disc runs out, its job is made by itself; running twice doesn't double it.
    Carbon::setTestNow(Carbon::parse('2027-03-01 06:50', 'Africa/Johannesburg'));
    Artisan::call('assets:due');
    Artisan::call('assets:due');
    expect($this->ws->within(fn () => DB::table('work_jobs')->pluck('title')->all()))->toBe(['Renew Roadworthy: Toyota Hilux', 'Renew Licence disc: Toyota Hilux']);
});

it('logs trips into the logbook and a trip past the service kilometres makes the service job', function (): void {
    $v = bakkie();
    $plan = api('POST', "assets/{$v['id']}/plans", ['name' => 'Service', 'every_meter' => 15_000, 'last_done_meter' => 70_000, 'lead_meter' => 500])->assertCreated()->json('data');
    expect($plan)->toMatchArray(['state' => 'ok', 'due_meter' => 85_000, 'job_id' => null]);

    actAs($this->ws, $this->thabo);
    $ref = (string) Str::uuid7();
    $trip = api('POST', "assets/{$v['id']}/trips", ['trip_on' => '2027-01-20', 'from_place' => 'Soweto office', 'to_place' => 'Client site, Midrand',
        'purpose' => 'business', 'reason' => 'Install network', 'odometer_end' => 84_610, 'client_ref' => $ref])->assertCreated()->json('data');
    expect($trip)->toMatchArray(['km' => 410, 'odometer_start' => 84_200, 'driver' => $this->thabo->name]);
    // The phone sends it again after a dropped signal: still one trip.
    api('POST', "assets/{$v['id']}/trips", ['trip_on' => '2027-01-20', 'from_place' => 'Soweto office', 'to_place' => 'Client site, Midrand',
        'purpose' => 'business', 'odometer_end' => 84_610, 'client_ref' => $ref])->assertCreated();
    api('POST', "assets/{$v['id']}/trips", ['trip_on' => '2027-01-20', 'from_place' => 'Home', 'to_place' => 'Shops', 'purpose' => 'private', 'odometer_end' => 84_640])->assertCreated();
    api('POST', "assets/{$v['id']}/trips", ['trip_on' => '2027-01-20', 'from_place' => 'Office', 'to_place' => 'Depot', 'purpose' => 'business', 'odometer_end' => 84_600])
        ->assertUnprocessable()->assertJsonPath('errors.odometer_end.0', 'More than the start.');

    // Within 500 km of the service: the job is made by the trip, nobody runs anything.
    $after = api('GET', "assets/{$v['id']}")->json('data');
    expect($after['meter_reading'])->toBe(84_640)->and($after['plans'][0]['state'])->toBe('due')->and($after['plans'][0]['job_id'])->not->toBeNull();
    $log = api('GET', "assets/{$v['id']}/trips?from=2027-01-01&to=2027-01-31")->assertOk()->json('data');
    expect($log)->toMatchArray(['business_km' => 410, 'private_km' => 30])->and($log['trips'])->toHaveCount(2);
});

it('brings delivery vans over with their papers and service date, and stops their reminders there', function (): void {
    api('PUT', "companies/{$this->ekasi}/modules/delivery", ['on' => true])->assertOk();
    api('POST', "companies/{$this->ekasi}/fleet/vehicles", ['registration' => 'nd 123-456', 'description' => 'Isuzu NPR 400', 'driver_id' => $this->thabo->id,
        'disc_expires_on' => '2027-06-30', 'service_due_on' => '2027-03-01'])->assertCreated();
    expect(api('GET', "assets?company_id={$this->ekasi}")->json('summary.vans_to_move'))->toBe(1);

    expect(api('POST', 'assets/move-delivery-vans', ['company_id' => $this->ekasi])->assertCreated()->json('data.moved'))->toBe(1);
    $a = api('GET', "assets?company_id={$this->ekasi}")->json();
    expect($a['summary']['vans_to_move'])->toBe(0)->and($a['data'][0])->toMatchArray(['name' => 'ND 123-456, Isuzu NPR 400', 'kind' => 'vehicle', 'holder' => $this->thabo->name]);
    $v = api('GET', "assets/{$a['data'][0]['id']}")->json('data');
    expect($v['plans'][0])->toMatchArray(['name' => 'Service', 'due_on' => '2027-03-01'])->and($v['papers'][0])->toMatchArray(['label' => 'Licence disc', 'expires_on' => '2027-06-30']);
    expect(api('GET', "companies/{$this->ekasi}/fleet")->json('data'))->toMatchArray(['moved_to_equipment' => 1])
        ->and(api('GET', "companies/{$this->ekasi}/fleet")->json('data.vehicles'))->toBe([]);
    // Running it again moves nothing more.
    expect(api('POST', 'assets/move-delivery-vans', ['company_id' => $this->ekasi])->json('data.moved'))->toBe(0);
});

it('keeps staff to logging trips and another workspace out', function (): void {
    $v = bakkie();
    actAs($this->ws, $this->thabo);
    api('POST', 'assets/move-delivery-vans', ['company_id' => $this->ekasi])->assertForbidden();
    api('PATCH', "assets/{$v['id']}", ['disc_expires_on' => '2028-01-01'])->assertForbidden();

    $other = Workspace::create('Other Group', ['Other Co']);
    actAs($other, $other->owner);
    $this->withHeader('Origin', 'http://'.$other->host())->getJson($other->url("assets/{$v['id']}/trips"))->assertNotFound();
    $this->withHeader('Origin', 'http://'.$other->host())->postJson($other->url("assets/{$v['id']}/trips"), ['trip_on' => '2027-01-20', 'from_place' => 'Office', 'to_place' => 'Depot',
        'purpose' => 'business', 'odometer_end' => 90_000])->assertNotFound();
    $other->within(fn () => expect(DB::table('asset_trips')->count() + DB::table('assets')->count())->toBe(0));
});
