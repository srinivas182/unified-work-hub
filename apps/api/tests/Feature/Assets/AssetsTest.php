<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * Sprint 41A (ADR-0115): the equipment register and planned maintenance that
 * makes its own jobs, by date or by reading, once per round, and records the
 * service when the job is closed as done.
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

it('keeps a register with tags, who has what, and the state of each', function (): void {
    $gen = api('POST', 'assets', ['company_id' => $this->ekasi, 'name' => 'Generator 6.5 kVA', 'kind' => 'equipment', 'make' => 'Honda', 'model' => 'EG6500',
        'serial' => 'GC-881234', 'location' => 'Main store, Soweto', 'cost_minor' => 2_499_900, 'meter_unit' => 'hours', 'meter_reading' => 312])->assertCreated()->json('data');
    $drill = api('POST', 'assets', ['company_id' => $this->ekasi, 'name' => 'Hammer drill', 'kind' => 'tool', 'holder_id' => $this->thabo->id])->assertCreated()->json('data');
    expect($gen)->toMatchArray(['tag' => 'A-0001', 'status' => 'in_use', 'meter_reading' => 312])
        ->and($drill)->toMatchArray(['tag' => 'A-0002', 'holder' => $this->thabo->name])
        ->and($gen['events'][0])->toMatchArray(['kind' => 'reading', 'meter' => 312, 'note' => 'Starting reading']);
    api('POST', 'assets', ['company_id' => $this->ekasi, 'name' => 'Copy', 'tag' => 'a-0001'])->assertUnprocessable()->assertJsonPath('errors.tag.0', 'Another asset already has this tag.');

    $changed = api('PATCH', "assets/{$drill['id']}", ['status' => 'in_repair', 'holder_id' => null])->assertOk()->json('data');
    expect(collect($changed['events'])->pluck('note')->all())->toContain('In for repair', 'Handed back');
    $list = api('GET', "assets?company_id={$this->ekasi}")->assertOk();
    expect($list->json('summary'))->toMatchArray(['assets' => 2, 'value_minor' => 2_499_900, 'in_repair' => 1]);
});

it('makes the maintenance job when a date plan comes due, once, and records the service when it is done', function (): void {
    $gen = api('POST', 'assets', ['company_id' => $this->ekasi, 'name' => 'Generator 6.5 kVA'])->assertCreated()->json('data');
    $plan = api('POST', "assets/{$gen['id']}/plans", ['name' => 'Service', 'every_months' => 6, 'last_done_on' => '2026-07-31', 'owner_id' => $this->thabo->id,
        'checklist' => "Change the oil\nClean the air filter"])->assertCreated()->json('data');
    // Due on 31 Jan, 11 days away, inside the 14-day lead: the job is made straight away.
    expect($plan)->toMatchArray(['state' => 'due', 'due_on' => '2027-01-31', 'left_days' => 11, 'every' => 'every 6 months'])->and($plan['job_id'])->not->toBeNull();
    $job = api('GET', "jobs/{$plan['job_id']}")->assertOk()->json('data');
    expect($job['title'])->toBe('Service: Generator 6.5 kVA')
        ->and($job['owner']['id'])->toBe($this->thabo->id)
        ->and($job['description'])->toContain('- Change the oil')
        ->and($job['source'])->toMatchArray(['module' => 'assets', 'id' => $gen['id']]);
    // Saving the plan again doesn't make a second job.
    api('PATCH', "asset-plans/{$plan['id']}", ['lead_days' => 20])->assertOk();
    expect($this->ws->within(fn () => DB::table('work_jobs')->count()))->toBe(1);

    api('PATCH', "jobs/{$plan['job_id']}", ['status' => 'done'])->assertOk();
    $after = api('GET', "assets/{$gen['id']}")->json('data');
    expect($after['plans'][0])->toMatchArray(['state' => 'ok', 'last_done_on' => '2027-01-20', 'due_on' => '2027-07-20', 'job_id' => null])
        ->and($after['events'][0])->toMatchArray(['kind' => 'service', 'note' => 'Service', 'job_id' => $plan['job_id']]);
});

it('makes the job on the morning the lead window opens, without anyone running anything', function (): void {
    $gen = api('POST', 'assets', ['company_id' => $this->ekasi, 'name' => 'Air conditioner, server room'])->assertCreated()->json('data');
    $plan = api('POST', "assets/{$gen['id']}/plans", ['name' => 'Clean filters', 'every_months' => 3, 'last_done_on' => '2026-11-15', 'lead_days' => 7])->assertCreated()->json('data');
    expect($plan)->toMatchArray(['state' => 'ok', 'due_on' => '2027-02-15', 'job_id' => null]);

    Carbon::setTestNow(Carbon::parse('2027-02-08 06:50', 'Africa/Johannesburg'));
    Artisan::call('assets:due');
    $plan = api('GET', "assets/{$gen['id']}")->json('data.plans.0');
    expect($plan['state'])->toBe('due')->and($plan['job_id'])->not->toBeNull();
    Artisan::call('assets:due');
    expect($this->ws->within(fn () => DB::table('work_jobs')->count()))->toBe(1);
});

it('makes the job when a reading brings a meter plan due', function (): void {
    $bakkie = api('POST', 'assets', ['company_id' => $this->ekasi, 'name' => 'Toyota Hilux', 'kind' => 'vehicle', 'meter_unit' => 'km', 'meter_reading' => 40200])->assertCreated()->json('data');
    $plan = api('POST', "assets/{$bakkie['id']}/plans", ['name' => 'Service', 'every_months' => 12, 'every_meter' => 15000, 'last_done_on' => '2026-06-01', 'last_done_meter' => 30000])->assertCreated()->json('data');
    expect($plan)->toMatchArray(['state' => 'ok', 'due_meter' => 45000, 'left_meter' => 4800, 'lead_meter' => 1000, 'every' => 'every 12 months or 15 000 km, whichever comes first']);

    actAs($this->ws, $this->thabo);
    api('POST', "assets/{$bakkie['id']}/readings", ['reading' => 40100])->assertUnprocessable()->assertJsonPath('detail', 'The last reading was 40 200 km. A new one can’t be lower.');
    $read = api('POST', "assets/{$bakkie['id']}/readings", ['reading' => 44120])->assertCreated()->json('data');
    expect($read['plans'][0])->toMatchArray(['state' => 'due', 'left_meter' => 880])->and($read['plans'][0]['job_id'])->not->toBeNull();
    // Staff add readings and report faults, but don't set up maintenance.
    api('POST', "assets/{$bakkie['id']}/plans", ['name' => 'Tyres', 'every_meter' => 40000])->assertForbidden();
});

it('doesn’t remake a cancelled job by itself, but makes one when asked', function (): void {
    $gen = api('POST', 'assets', ['company_id' => $this->ekasi, 'name' => 'Generator'])->assertCreated()->json('data');
    $plan = api('POST', "assets/{$gen['id']}/plans", ['name' => 'Service', 'every_months' => 6, 'next_due_on' => '2027-01-25'])->assertCreated()->json('data');
    api('PATCH', "jobs/{$plan['job_id']}", ['status' => 'cancelled'])->assertOk();
    Artisan::call('assets:due');
    $now = api('GET', "assets/{$gen['id']}")->json('data.plans.0');
    expect($now)->toMatchArray(['state' => 'due', 'job_id' => null]);
    $made = api('POST', "asset-plans/{$plan['id']}/job")->assertCreated()->json('data');
    expect($made['job_id'])->not->toBeNull();
    api('POST', "asset-plans/{$plan['id']}/job")->assertStatus(409);
});

it('takes fault reports from staff and can make a repair job', function (): void {
    $printer = api('POST', 'assets', ['company_id' => $this->ekasi, 'name' => 'Office printer', 'kind' => 'it'])->assertCreated()->json('data');
    actAs($this->ws, $this->thabo);
    $fault = api('POST', "assets/{$printer['id']}/log", ['kind' => 'fault', 'note' => 'Paper jams every second page', 'make_job' => true])->assertCreated()->json('data');
    expect($fault['job']['reference'])->not->toBeNull();
    api('POST', "assets/{$printer['id']}/log", ['kind' => 'repair', 'note' => 'Replaced the roller', 'cost_minor' => 45000])->assertForbidden();
    actAs($this->ws, $this->admin);
    api('POST', "assets/{$printer['id']}/log", ['kind' => 'repair', 'note' => 'Replaced the roller', 'cost_minor' => 45000])->assertCreated();
    expect(collect(api('GET', "assets/{$printer['id']}")->json('data.events'))->pluck('kind')->take(2)->all())->toBe(['repair', 'fault']);
});

it('keeps assets to their company and group', function (): void {
    $gen = api('POST', 'assets', ['company_id' => $this->ekasi, 'name' => 'Generator'])->assertCreated()->json('data');
    $other = Workspace::create('Other Group', ['Other Co']);
    expect($other->within(fn () => DB::table('assets')->count()))->toBe(0)->and($other->within(fn () => DB::table('asset_plans')->count()))->toBe(0);
    actAs($other, $other->owner);
    $this->withHeader('Origin', 'http://'.$other->host())->getJson($other->url("assets/{$gen['id']}"))->assertNotFound();
});
