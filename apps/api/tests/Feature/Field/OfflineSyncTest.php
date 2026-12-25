<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\Workspace;

/*
 * Sprint 42C (ADR-0120), the Sprint 42 done-when: a technician completes a job
 * with no signal; it syncs when back online, with the times it really happened.
 */

beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    Storage::fake('local');
    Carbon::setTestNow(Carbon::parse('2027-02-01 07:00', 'Africa/Johannesburg'));
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->origin = 'http://'.$this->ws->host();
    $this->co = $this->ws->companyId('Ekasi iT Solutions');
    $this->admin = $this->ws->addMember('company_admin', 'Ekasi iT Solutions');
    $this->sipho = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    actAs($this->ws, $this->admin);
    api('PUT', "companies/{$this->co}/modules/field", ['on' => true])->assertOk();
    $this->job = api('POST', 'jobs', ['company_id' => $this->co, 'title' => 'Fix fibre router, Mokoena Attorneys'])->assertCreated()->json('data');
    $this->visit = api('POST', "jobs/{$this->job['id']}/visits", ['technician_id' => $this->sipho->id, 'starts_at' => '2027-02-01T10:00:00+02:00',
        'address' => '12 Main Rd, Midrand'])->json('data');
});

afterEach(fn () => Carbon::setTestNow());

it('takes a whole visit done with no signal, in order, hours later, with the real times, and closes the job', function (): void {
    actAs($this->ws, $this->sipho);
    // Sipho's phone had no signal from 09:40 to 13:00. It sends everything at 13:00.
    Carbon::setTestNow(Carbon::parse('2027-02-01 13:00', 'Africa/Johannesburg'));
    $v = $this->visit['id'];
    api('POST', "visits/{$v}/step", ['step' => 'on_the_way', 'at' => '2027-02-01T09:40:00+02:00'])->assertOk();
    api('POST', "visits/{$v}/step", ['step' => 'arrived', 'at' => '2027-02-01T10:05:00+02:00'])->assertOk();
    $this->post($this->ws->url("visits/{$v}/report"), ['answers' => json_encode(['work_done' => 'Replaced the router; tested 100 Mbps.', 'tested' => 'yes']),
        'photos' => [UploadedFile::fake()->image('after.jpg')], 'photo_fields' => ['photos'], 'signature' => 'M10 60 L40 30 L70 80', 'signed_by' => 'Lerato Dlamini',
        'client_ref' => (string) Str::uuid7()], ['Origin' => $this->origin, 'Accept' => 'application/json'])->assertCreated();
    api('POST', "visits/{$v}/step", ['step' => 'done', 'outcome' => 'Router replaced', 'at' => '2027-02-01T11:40:00+02:00'])->assertOk();

    $row = $this->ws->within(fn () => DB::table('field_visits')->where('id', $v)->first());
    expect($row->status)->toBe('done')
        ->and(Carbon::parse($row->on_way_at)->setTimezone('Africa/Johannesburg')->format('H:i'))->toBe('09:40')
        ->and(Carbon::parse($row->arrived_at)->setTimezone('Africa/Johannesburg')->format('H:i'))->toBe('10:05')
        ->and(Carbon::parse($row->finished_at)->setTimezone('Africa/Johannesburg')->format('H:i'))->toBe('11:40');
    actAs($this->ws, $this->admin);
    expect(api('GET', "jobs/{$this->job['id']}")->json('data.status_category'))->toBe('done')
        ->and(api('GET', "visits/{$v}/card")->json('data.report.signed_by'))->toBe('Lerato Dlamini');
    // A phone clock far in the future isn't believed.
    $job2 = api('POST', 'jobs', ['company_id' => $this->co, 'title' => 'Second job'])->json('data');
    $other = api('POST', "jobs/{$job2['id']}/visits", [])->assertCreated()->json('data');
    api('POST', "visits/{$other['id']}/step", ['step' => 'arrived', 'at' => '2030-01-01T10:00:00+02:00'])->assertOk();
    expect(Carbon::parse($this->ws->within(fn () => DB::table('field_visits')->where('id', $other['id'])->value('arrived_at')))->year)->toBe(2027);
});

it('won’t move a visit away from a technician who has started it, maybe with no signal', function (): void {
    actAs($this->ws, $this->sipho);
    api('POST', "visits/{$this->visit['id']}/step", ['step' => 'on_the_way'])->assertOk();
    actAs($this->ws, $this->admin);
    $thabo = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    api('PATCH', "visits/{$this->visit['id']}", ['technician_id' => $thabo->id])->assertUnprocessable()
        ->assertJsonPath('detail', 'The technician has started this visit. Book another visit instead.');
    api('PATCH', "visits/{$this->visit['id']}", ['notes' => 'Gate code 1234'])->assertOk(); // notes are fine
});
