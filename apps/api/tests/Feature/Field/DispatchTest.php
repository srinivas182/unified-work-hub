<?php

declare(strict_types=1);

use App\Modules\Field\Notifications\VisitNews;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Support\Workspace;

/*
 * Sprint 42A (ADR-0118): visits on jobs, the dispatch board with warnings,
 * route order without maps, and a visit's steps on the day closing the job.
 */

beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    Carbon::setTestNow(Carbon::parse('2027-02-01 07:00', 'Africa/Johannesburg'));
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->origin = 'http://'.$this->ws->host();
    $this->co = $this->ws->companyId('Ekasi iT Solutions');
    $this->admin = $this->ws->addMember('company_admin', 'Ekasi iT Solutions');
    $this->sipho = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->thabo = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    actAs($this->ws, $this->admin);
    api('PUT', "companies/{$this->co}/modules/field", ['on' => true])->assertOk();
    $this->job = fn (string $title) => api('POST', 'jobs', ['company_id' => $this->co, 'title' => $title])->assertCreated()->json('data');
});

afterEach(fn () => Carbon::setTestNow());

it('books visits, tells the technician, and shows the day with what nobody has yet', function (): void {
    $job = ($this->job)('Install Wi-Fi, Mokoena Attorneys');
    $v = api('POST', "jobs/{$job['id']}/visits", ['technician_id' => $this->sipho->id, 'starts_at' => '2027-02-01T09:00:00+02:00', 'minutes' => 120,
        'address' => '12 Main Rd, Midrand, 1685', 'contact_name' => 'Lerato', 'contact_phone' => '082 555 0101'])->assertCreated()->json('data');
    expect($v)->toMatchArray(['area' => 'Midrand', 'technician' => $this->sipho->name, 'status' => 'planned', 'starts_at' => '2027-02-01T07:00:00+00:00', 'ends_at' => '2027-02-01T09:00:00+00:00'])
        ->and($v['maps_url'])->toContain('google.com/maps/dir/?api=1&destination=12%20Main%20Rd');
    Notification::assertSentTo($this->sipho, VisitNews::class, fn ($n) => $n->sentence() === "New visit: {$job['reference']} on Mon 1 Feb, 09:00, 12 Main Rd, Midrand, 1685");
    // It's on Sipho's calendar as a site visit for the job (and his Outlook or Google calendar, if connected).
    $entry = $this->ws->within(fn () => DB::table('calendar_events')->where('organiser_id', $this->sipho->id)->first());
    expect($entry)->not->toBeNull()->and($entry->kind)->toBe('site_visit')->and($entry->job_id)->toBe($job['id']);
    api('PATCH', "visits/{$v['id']}", ['technician_id' => null])->assertOk();
    expect($this->ws->within(fn () => DB::table('calendar_events')->where('id', $entry->id)->value('status')))->toBe('cancelled');
    api('PATCH', "visits/{$v['id']}", ['technician_id' => $this->sipho->id])->assertOk();
    api('POST', "jobs/{$job['id']}/visits", ['address' => '5 Vilakazi St, Orlando West, Soweto'])->assertCreated(); // not booked yet

    $board = api('GET', "field/board?company_id={$this->co}&date=2027-02-01")->assertOk()->json('data');
    expect($board['summary'])->toMatchArray(['visits' => 1, 'waiting' => 1])
        ->and($board['technicians'][0])->toMatchArray(['name' => $this->sipho->name, 'booked_minutes' => 120])
        ->and($board['waiting'][0]['area'])->toBe('Soweto');
});

it('warns about two visits at once, someone on leave and a long day', function (): void {
    $job = ($this->job)('Network audit');
    foreach ([['09:00', 300], ['11:00', 300]] as [$at, $min]) {
        api('POST', "jobs/{$job['id']}/visits", ['technician_id' => $this->thabo->id, 'starts_at' => "2027-02-02T{$at}:00+02:00", 'minutes' => $min])->assertCreated();
    }
    // Approved leave for Thabo that day (only "away" reaches field service, not the reason or type).
    $this->ws->within(fn () => DB::table('leave_requests')->insert(['id' => (string) Str::uuid7(), 'group_id' => $this->ws->group->id, 'company_id' => $this->co,
        'staff_record_id' => (string) Str::uuid7(), 'user_id' => $this->thabo->id, 'leave_type_id' => (string) Str::uuid7(),
        'starts_on' => '2027-02-01', 'ends_on' => '2027-02-03', 'days' => 3, 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]));
    $row = collect(api('GET', "field/board?company_id={$this->co}&date=2027-02-02")->json('data.technicians'))->firstWhere('id', $this->thabo->id);
    $kinds = array_column($row['warnings'], 'kind');
    expect($kinds)->toBe(['away', 'overlap', 'long'])->and($row['away'])->toBeTrue();
});

it('puts a day in route order: same area together, times one after the other', function (): void {
    $job = ($this->job)('Printer rollout');
    $add = fn (string $at, string $address) => api('POST', "jobs/{$job['id']}/visits", ['technician_id' => $this->sipho->id, 'starts_at' => "2027-02-03T{$at}:00+02:00", 'minutes' => 60, 'address' => $address])->json('data');
    $add('08:00', '1 Rivonia Rd, Sandton');
    $add('09:00', '4 Old Pretoria Rd, Midrand');
    $add('10:00', '9 West St, Sandton');
    $day = api('POST', 'field/route-order', ['company_id' => $this->co, 'technician_id' => $this->sipho->id, 'date' => '2027-02-03'])->assertOk()->json('data');
    $row = collect($day['technicians'])->firstWhere('id', $this->sipho->id);
    $times = array_map(fn (array $v): string => Carbon::parse($v['starts_at'])->setTimezone('Africa/Johannesburg')->format('H:i').' '.$v['area'], $row['visits']);
    // Sandton, Sandton (10 minutes apart), then Midrand (30 minutes to get there).
    expect($times)->toBe(['08:00 Sandton', '09:10 Sandton', '10:40 Midrand']);
});

it('moves a visit on through the day and closes the job when the last visit is done', function (): void {
    $job = ($this->job)('Fix fibre router');
    $v = api('POST', "jobs/{$job['id']}/visits", ['technician_id' => $this->sipho->id, 'starts_at' => '2027-02-01T10:00:00+02:00'])->json('data');
    actAs($this->ws, $this->sipho);
    expect(api('GET', 'field/my-visits?date=2027-02-01')->json('data.0.id'))->toBe($v['id']);
    api('POST', "visits/{$v['id']}/step", ['step' => 'arrived'])->assertOk();
    api('POST', "visits/{$v['id']}/step", ['step' => 'on_the_way'])->assertUnprocessable(); // can't go back
    api('POST', "visits/{$v['id']}/step", ['step' => 'not_done'])->assertUnprocessable()->assertJsonPath('errors.outcome.0', 'Needed.');
    $done = api('POST', "visits/{$v['id']}/step", ['step' => 'done', 'outcome' => 'Replaced the router; tested 100 Mbps.'])->assertOk()->json('data');
    expect($done)->toMatchArray(['status' => 'done', 'outcome' => 'Replaced the router; tested 100 Mbps.']);
    // Sent again after a lost reply: nothing changes.
    api('POST', "visits/{$v['id']}/step", ['step' => 'done'])->assertOk();
    actAs($this->ws, $this->admin);
    expect(api('GET', "jobs/{$job['id']}")->json('data.status_category'))->toBe('done');
});

it('keeps staff to their own visits and another workspace out', function (): void {
    $job = ($this->job)('Survey');
    $v = api('POST', "jobs/{$job['id']}/visits", ['technician_id' => $this->sipho->id, 'starts_at' => '2027-02-01T10:00:00+02:00'])->json('data');
    actAs($this->ws, $this->thabo);
    api('GET', "field/board?company_id={$this->co}")->assertForbidden();
    api('POST', "visits/{$v['id']}/step", ['step' => 'arrived'])->assertNotFound();
    api('PATCH', "visits/{$v['id']}", ['technician_id' => $this->thabo->id])->assertNotFound();

    $other = Workspace::create('Other Group', ['Other Co']);
    actAs($other, $other->owner);
    $this->withHeader('Origin', 'http://'.$other->host())->putJson($other->url('companies/'.$other->companyId('Other Co').'/modules/field'), ['on' => true])->assertOk();
    $o = fn (string $m, string $path, array $body = []) => $this->withHeader('Origin', 'http://'.$other->host())->json($m, $other->url($path), $body);
    $o('GET', "jobs/{$job['id']}/visits")->assertNotFound();
    $o('POST', "visits/{$v['id']}/step", ['step' => 'arrived'])->assertNotFound();
    $other->within(fn () => expect(DB::table('field_visits')->count())->toBe(0));
});
