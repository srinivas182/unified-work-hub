<?php

declare(strict_types=1);

use App\Modules\Compliance\Notifications\PopiaNews;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * Sprint 44B (ADR-0125): POPIA records.
 */

beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    Carbon::setTestNow(Carbon::parse('2027-02-08 09:00', 'Africa/Johannesburg'));
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->origin = 'http://'.$this->ws->host();
    $this->co = $this->ws->companyId('Ekasi iT Solutions');
    $this->io = $this->ws->addMember('company_admin', 'Ekasi iT Solutions');
    $this->staff = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    actAs($this->ws, $this->ws->owner);
    api('PUT', "companies/{$this->co}/modules/compliance", ['on' => true])->assertOk();
    actAs($this->ws, $this->io);
});

afterEach(fn () => Carbon::setTestNow());

it('names the Information Officer, fills the register from suggestions, and says what’s still to do', function (): void {
    $o = api('GET', "compliance/popia?company_id={$this->co}")->assertOk()->json('data');
    expect($o['todo'])->toContain('Name your Information Officer.')->and($o['portal'])->toBe('https://eservices.inforegulator.org.za');

    api('PUT', 'compliance/popia', ['company_id' => $this->co, 'officer_id' => $this->io->id, 'registered_on' => '2027-01-15', 'registration_ref' => 'IO-2027-118',
        'paia_manual_on' => '2027-01-20', 'paia_manual_url' => 'https://ekasi.example/paia'])->assertOk();
    $reg = api('GET', "compliance/popia/register?company_id={$this->co}")->json('data');
    expect(array_column($reg['suggestions'], 'key'))->toBe(['staff', 'clients', 'messages', 'leave', 'cctv']); // expenses and bookings are off
    $staff = api('POST', 'compliance/popia/register', ['company_id' => $this->co, 'from' => 'staff'])->assertCreated()->json('data');
    expect($staff)->toMatchArray(['name' => 'Staff records and payroll', 'basis_label' => 'The law requires it', 'special' => true])
        ->and($staff['kind_labels'])->toContain('Health information');
    api('POST', 'compliance/popia/register', ['company_id' => $this->co, 'name' => 'Newsletter', 'purpose' => 'Monthly news', 'people' => 'Subscribers', 'basis' => 'maybe'])
        ->assertUnprocessable()->assertJsonValidationErrors('basis');
    expect(api('GET', "compliance/popia?company_id={$this->co}")->json('data'))->toMatchArray(['todo' => [], 'activities' => 1])
        ->and(api('GET', "compliance/popia?company_id={$this->co}")->json('data.profile.officer'))->toBe($this->io->name);
});

it('gives a request 30 days with a job and reminders, extends it once, and closes it', function (): void {
    api('PUT', 'compliance/popia', ['company_id' => $this->co, 'officer_id' => $this->io->id])->assertOk();
    $r = api('POST', 'compliance/popia/requests', ['company_id' => $this->co, 'kind' => 'access', 'requester' => 'Thandi Mokoena', 'contact' => 'thandi@example.co.za',
        'received_on' => '2027-02-05'])->assertCreated()->json('data');
    expect($r)->toMatchArray(['due_on' => '2027-03-07', 'days_left' => 27, 'status' => 'open', 'can_extend' => true]);
    $job = $this->ws->within(fn () => DB::table('work_jobs')->where('id', $r['job_id'])->first());
    expect($job->title)->toBe('Answer by 7 Mar: See what we hold request from Thandi Mokoena')->and($job->owner_id)->toBe($this->io->id);

    Carbon::setTestNow(Carbon::parse('2027-02-28 06:20', 'Africa/Johannesburg'));
    Artisan::call('compliance:due');
    Notification::assertSentTo($this->io, PopiaNews::class, fn ($n) => $n->sentence() === 'A POPIA request must be answered within 7 days.');

    $x = api('POST', "compliance/popia/requests/{$r['id']}/extend", ['reason' => 'Records are in archive boxes off-site'])->assertOk()->json('data');
    expect($x)->toMatchArray(['due_on' => '2027-04-06', 'extended' => true, 'can_extend' => false]);
    api('POST', "compliance/popia/requests/{$r['id']}/extend", ['reason' => 'Again please'])->assertStatus(409);
    api('POST', "compliance/popia/requests/{$r['id']}/close", ['status' => 'done', 'outcome' => 'Sent her the records we hold by email.'])->assertOk()->assertJsonPath('data.status', 'done');
    expect(api('GET', "jobs/{$r['job_id']}")->json('data.status_category'))->toBe('done');
});

it('makes reporting a security compromise urgent, and records the Regulator’s reference and telling people', function (): void {
    $b = api('POST', 'compliance/popia/breaches', ['company_id' => $this->co, 'what_happened' => 'A laptop with client lists was stolen from a car.', 'kinds' => ['contact', 'nonsense'],
        'people_affected' => 240])->assertCreated()->json('data');
    expect($b)->toMatchArray(['kinds' => ['contact'], 'done' => false]);
    $job = $this->ws->within(fn () => DB::table('work_jobs')->where('id', $b['job_id'])->first());
    expect($job->priority)->toBe('urgent')->and($job->description)->toContain('https://eservices.inforegulator.org.za');
    Notification::assertSentTo($this->io, PopiaNews::class, fn ($n) => $n->kind === 'breach');

    api('PATCH', "compliance/popia/breaches/{$b['id']}", ['regulator' => true])->assertUnprocessable()->assertJsonValidationErrors('regulator_ref');
    api('PATCH', "compliance/popia/breaches/{$b['id']}", ['regulator' => true, 'regulator_ref' => 'SC-2027-00451'])->assertOk()->assertJsonPath('data.done', false);
    api('PATCH', "compliance/popia/breaches/{$b['id']}", ['people_told' => true, 'people_told_how' => 'Email to each client'])->assertOk()->assertJsonPath('data.done', true);
    expect(api('GET', "jobs/{$b['job_id']}")->json('data.status_category'))->toBe('done');
});

it('keeps POPIA records to the Information Officer and owners, and to each workspace', function (): void {
    $r = api('POST', 'compliance/popia/requests', ['company_id' => $this->co, 'kind' => 'deletion', 'requester' => 'Sipho', 'received_on' => '2027-02-08'])->json('data');
    actAs($this->ws, $this->staff);
    api('GET', "compliance/popia?company_id={$this->co}")->assertForbidden();
    api('POST', "compliance/popia/requests/{$r['id']}/close", ['status' => 'done', 'outcome' => 'done'])->assertNotFound();

    $other = Workspace::create('Other Group', ['Other Co']);
    actAs($other, $other->owner);
    $oco = $other->companyId('Other Co');
    $this->withHeader('Origin', 'http://'.$other->host())->putJson($other->url("companies/{$oco}/modules/compliance"), ['on' => true])->assertOk();
    $this->withHeader('Origin', 'http://'.$other->host())->postJson($other->url("compliance/popia/requests/{$r['id']}/close"), ['status' => 'done', 'outcome' => 'done'])->assertNotFound();
    $other->within(fn () => expect(DB::table('popia_requests')->count())->toBe(0));
});
