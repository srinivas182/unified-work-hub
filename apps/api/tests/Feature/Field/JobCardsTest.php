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
 * Sprint 42B (ADR-0119): job cards as data, filled in on site with photos and
 * the client's signature, checked against the card, and the service report.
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
    $this->job = api('POST', 'jobs', ['company_id' => $this->co, 'title' => 'Fix fibre router'])->assertCreated()->json('data');
    $this->visit = api('POST', "jobs/{$this->job['id']}/visits", ['technician_id' => $this->sipho->id, 'starts_at' => '2027-02-01T10:00:00+02:00',
        'address' => '12 Main Rd, Midrand'])->json('data');
});

afterEach(fn () => Carbon::setTestNow());

const SIGN = 'M10 60 L40 30 L70 80 L120 40';

it('uses a built-in service report until the company makes its own card', function (): void {
    expect(api('GET', "field/cards?company_id={$this->co}")->json('data.0'))->toMatchArray(['id' => null, 'name' => 'Service report', 'signature' => 'required']);
    $card = api('POST', 'field/cards', ['company_id' => $this->co, 'name' => 'Aircon service', 'signature' => 'optional', 'fields' => [
        ['label' => 'Gas pressure (kPa)', 'type' => 'number', 'required' => true],
        ['label' => 'Checks', 'type' => 'checklist', 'required' => true, 'options' => ['Filters cleaned', 'Drain clear']],
        ['label' => 'Unit condition', 'type' => 'choice', 'options' => ['Good', 'Needs repair']],
        ['label' => 'Before and after', 'type' => 'photo'],
    ]])->assertCreated()->json('data');
    expect(array_column($card['fields'], 'key'))->toBe(['gas_pressure_kpa', 'checks', 'unit_condition', 'before_and_after']);
    api('POST', 'field/cards', ['company_id' => $this->co, 'name' => 'Copy', 'signature' => 'off', 'fields' => [['label' => 'A', 'type' => 'text']]])
        ->assertUnprocessable()->assertJsonPath('errors.job_type_key.0', 'Already has a card.');
    api('POST', 'field/cards', ['company_id' => $this->co, 'name' => 'Bad', 'job_type_key' => 'x', 'signature' => 'off', 'fields' => [['label' => 'Pick', 'type' => 'choice', 'options' => ['Only']]]])
        ->assertUnprocessable();
    actAs($this->ws, $this->sipho);
    expect(api('GET', "visits/{$this->visit['id']}/card")->json('data.card.name'))->toBe('Aircon service');
});

it('takes the job card with photos and the signature, checks it, and makes the service report', function (): void {
    actAs($this->ws, $this->sipho);
    $base = ['answers' => json_encode(['tested' => 'yes', 'follow_up' => '']), 'signature' => SIGN, 'signed_by' => 'Lerato Dlamini'];
    api('POST', "visits/{$this->visit['id']}/report", $base)->assertUnprocessable()->assertJsonPath('errors.work_done.0', 'Fill in “What was done”.');
    api('POST', "visits/{$this->visit['id']}/report", [...$base, 'answers' => json_encode(['work_done' => 'Replaced router', 'tested' => 'yes']), 'signature' => null])
        ->assertUnprocessable()->assertJsonPath('errors.signature.0', 'Ask the client to sign and type their name.');
    api('POST', "visits/{$this->visit['id']}/report", [...$base, 'answers' => json_encode(['work_done' => 'x', 'tested' => 'yes']), 'signature' => '<script>'])
        ->assertUnprocessable();

    $ref = (string) Str::uuid7();
    $r = $this->post($this->ws->url("visits/{$this->visit['id']}/report"), [...$base, 'answers' => json_encode(['work_done' => 'Replaced the router; tested 100 Mbps.', 'tested' => 'yes']),
        'photos' => [UploadedFile::fake()->image('after.jpg', 800, 600)], 'photo_fields' => ['photos'], 'client_ref' => $ref], ['Origin' => $this->origin, 'Accept' => 'application/json'])
        ->assertCreated()->json('data');
    expect($r['answers'])->toBe(['work_done' => 'Replaced the router; tested 100 Mbps.', 'tested' => true, 'follow_up' => null])
        ->and($r['photos'])->toHaveCount(1)->and($r['signed_by'])->toBe('Lerato Dlamini')->and($r['signature'])->toStartWith('data:image/svg+xml;base64,');
    // The phone sends it again: still one report.
    api('POST', "visits/{$this->visit['id']}/report", [...$base, 'answers' => json_encode(['work_done' => 'x', 'tested' => 'yes']), 'client_ref' => $ref])->assertCreated();
    expect($this->ws->within(fn () => DB::table('field_visit_reports')->count()))->toBe(1);

    $pdf = api('GET', "visits/{$this->visit['id']}/report.pdf")->assertOk();
    expect(substr((string) $pdf->getContent(), 0, 4))->toBe('%PDF');
    // The client's private link opens it with no account; a tampered link doesn't.
    auth()->forgetGuards();
    $this->withHeader('Origin', $this->origin)->get($r['share_url'])->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->withHeader('Origin', $this->origin)->get($r['share_url'].'x')->assertForbidden();
});

it('keeps job cards to the technician and the planners, and another workspace out', function (): void {
    $thabo = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    actAs($this->ws, $thabo);
    api('GET', "visits/{$this->visit['id']}/card")->assertNotFound();
    api('POST', "visits/{$this->visit['id']}/report", ['answers' => '{}'])->assertNotFound();
    api('GET', "field/cards?company_id={$this->co}")->assertForbidden();

    $other = Workspace::create('Other Group', ['Other Co']);
    actAs($other, $other->owner);
    $this->withHeader('Origin', 'http://'.$other->host())->putJson($other->url('companies/'.$other->companyId('Other Co').'/modules/field'), ['on' => true])->assertOk();
    $this->withHeader('Origin', 'http://'.$other->host())->getJson($other->url("visits/{$this->visit['id']}/card"))->assertNotFound();
    $other->within(fn () => expect(DB::table('field_visit_reports')->count() + DB::table('field_card_templates')->count())->toBe(0));
});
