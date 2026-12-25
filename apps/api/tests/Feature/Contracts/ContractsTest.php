<?php

declare(strict_types=1);

use App\Modules\Contracts\Notifications\ContractNews;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Workspace;

/*
 * Sprint 43B (ADR-0122): contracts and renewal alerts. The done-when: a
 * contract renewal alert fires, on its own, at the right time.
 */

beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    Storage::fake('local');
    Carbon::setTestNow(Carbon::parse('2027-01-10 09:00', 'Africa/Johannesburg'));
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->origin = 'http://'.$this->ws->host();
    $this->co = $this->ws->companyId('Ekasi iT Solutions');
    $this->admin = $this->ws->addMember('company_admin', 'Ekasi iT Solutions');
    $this->finance = $this->ws->addMember('finance', 'Ekasi iT Solutions');
    actAs($this->ws, $this->admin);
    api('PUT', "companies/{$this->co}/modules/contracts", ['on' => true])->assertOk();
});

afterEach(fn () => Carbon::setTestNow());

it('fires the renewal alert a month before the notice date, by itself, once, with a job to decide', function (): void {
    // Office lease: ends 31 May, 60 days' notice, so decide by 1 April; the alert is due 2 March.
    $c = api('POST', 'contracts', ['company_id' => $this->co, 'title' => 'Office lease, Braamfontein', 'party_kind' => 'supplier', 'party_name' => 'Growthpoint',
        'starts_on' => '2024-06-01', 'ends_on' => '2027-05-31', 'notice_days' => 60, 'renewal' => 'manual', 'value_minor' => 3_600_000, 'value_period' => 'month'])
        ->assertCreated()->json('data');
    expect($c)->toMatchArray(['decide_by' => '2027-04-01', 'state' => 'ok', 'yearly_minor' => 43_200_000, 'owner' => $this->admin->name]);
    expect($this->ws->within(fn () => DB::table('work_jobs')->count()))->toBe(0);

    Carbon::setTestNow(Carbon::parse('2027-03-02 06:40', 'Africa/Johannesburg'));
    Artisan::call('contracts:due');
    Artisan::call('contracts:due');
    $jobs = $this->ws->within(fn () => DB::table('work_jobs')->pluck('title')->all());
    expect($jobs)->toBe(['Decide on renewal: Office lease, Braamfontein']);
    Notification::assertSentTo($this->admin, ContractNews::class, fn ($n) => $n->sentence() === 'Up for renewal on 31 May 2027: Office lease, Braamfontein (Growthpoint), decide by Thu 1 Apr 2027');
    $now = api('GET', "contracts/{$c['id']}")->json('data');
    expect($now['state'])->toBe('decide')->and($now['job_id'])->not->toBeNull()->and($now['events'][0]['kind'])->toBe('alert');

    // A week before the notice date, a reminder; renewing closes the job and starts the next round.
    Carbon::setTestNow(Carbon::parse('2027-03-25 06:40', 'Africa/Johannesburg'));
    Artisan::call('contracts:due');
    expect(Notification::sent($this->admin, ContractNews::class)->count())->toBe(2);
    $renewed = api('POST', "contracts/{$c['id']}/renew", [])->assertOk()->json('data');
    expect($renewed)->toMatchArray(['ends_on' => '2028-05-31', 'decide_by' => '2028-04-01', 'state' => 'ok', 'job_id' => null]);
    expect(api('GET', "jobs/{$now['job_id']}")->json('data.status_category'))->toBe('done');
});

it('alerts as early as the owner asks', function (): void {
    $c = api('POST', 'contracts', ['company_id' => $this->co, 'title' => 'Fleet insurance', 'party_kind' => 'supplier', 'party_name' => 'Santam',
        'starts_on' => '2026-08-01', 'ends_on' => '2027-07-31', 'notice_days' => 30, 'alert_days' => 90])->assertCreated()->json('data');
    expect($c)->toMatchArray(['decide_by' => '2027-07-01', 'alert_days' => 90, 'state' => 'ok']);
    api('PATCH', "contracts/{$c['id']}", ['alert_days' => 45])->assertUnprocessable()->assertJsonValidationErrors('alert_days');

    Carbon::setTestNow(Carbon::parse('2027-04-02 06:40', 'Africa/Johannesburg'));
    Artisan::call('contracts:due');
    expect(api('GET', "contracts/{$c['id']}")->json('data.state'))->toBe('decide');
    Notification::assertSentTo($this->admin, ContractNews::class, fn ($n) => $n->kind === 'decide');
});

it('renews on its own on the end date when it’s set to, and closes ones that won’t renew', function (): void {
    $auto = api('POST', 'contracts', ['company_id' => $this->co, 'title' => 'Microsoft 365 licences', 'party_kind' => 'supplier', 'party_name' => 'Microsoft',
        'starts_on' => '2026-02-01', 'ends_on' => '2027-01-31', 'notice_days' => 0, 'renewal' => 'auto', 'renew_months' => 12])->json('data');
    $fixed = api('POST', 'contracts', ['company_id' => $this->co, 'title' => 'Support for Mokoena Attorneys', 'party_kind' => 'client', 'party_name' => 'Mokoena Attorneys',
        'starts_on' => '2026-02-01', 'ends_on' => '2027-01-31', 'notice_days' => 30, 'renewal' => 'manual'])->json('data');
    api('POST', "contracts/{$fixed['id']}/end")->assertOk()->assertJsonPath('data.status', 'ending');

    Carbon::setTestNow(Carbon::parse('2027-01-31 06:40', 'Africa/Johannesburg'));
    Artisan::call('contracts:due');
    expect(api('GET', "contracts/{$auto['id']}")->json('data'))->toMatchArray(['ends_on' => '2028-01-31', 'status' => 'active'])
        ->and(api('GET', "contracts/{$fixed['id']}")->json('data.status'))->toBe('ended');
    Notification::assertSentTo($this->admin, ContractNews::class, fn ($n) => $n->kind === 'auto_renewed' && str_contains($n->sentence(), 'now until 31 Jan 2028'));
    $list = api('GET', "contracts?company_id={$this->co}")->json();
    expect($list['summary'])->toMatchArray(['active' => 1]);
});

it('keeps the signed copy behind a short-lived link, and lets finance look but not change', function (): void {
    $c = api('POST', 'contracts', ['company_id' => $this->co, 'title' => 'Fibre line', 'party_kind' => 'supplier', 'party_name' => 'Vumatel', 'starts_on' => '2026-01-01'])->json('data');
    $with = $this->post($this->ws->url("contracts/{$c['id']}/file"), ['file' => UploadedFile::fake()->create('fibre-contract.pdf', 200, 'application/pdf')],
        ['Origin' => $this->origin, 'Accept' => 'application/json'])->assertOk()->json('data');
    expect($this->ws->within(fn () => DB::table('audit_events')->where('action', 'contracts.contract.file')->count()))->toBe(1);
    expect($with['file']['name'])->toBe('fibre-contract.pdf')->and($with['decide_by'])->toBeNull()->and($with['state'])->toBe('open');
    $this->withHeader('Origin', $this->origin)->get($with['file']['url'])->assertOk();
    $this->withHeader('Origin', $this->origin)->get($with['file']['url'].'x')->assertForbidden();

    actAs($this->ws, $this->finance);
    api('GET', "contracts/{$c['id']}")->assertOk();
    api('PATCH', "contracts/{$c['id']}", ['title' => 'Changed'])->assertForbidden();
    api('POST', 'contracts', ['company_id' => $this->co, 'title' => 'Cleaning', 'party_kind' => 'other', 'party_name' => 'Spotless', 'starts_on' => '2027-01-01'])->assertForbidden();

    $other = Workspace::create('Other Group', ['Other Co']);
    actAs($other, $other->owner);
    $oco = $other->companyId('Other Co');
    $this->withHeader('Origin', 'http://'.$other->host())->putJson($other->url("companies/{$oco}/modules/contracts"), ['on' => true])->assertOk();
    $this->withHeader('Origin', 'http://'.$other->host())->getJson($other->url("contracts/{$c['id']}"))->assertNotFound();
    $other->within(fn () => expect(DB::table('contracts')->count() + DB::table('contract_events')->count())->toBe(0));
});
