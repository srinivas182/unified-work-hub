<?php

declare(strict_types=1);

use App\Modules\Compliance\Notifications\ComplianceNews;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Workspace;

/*
 * Sprint 44A (ADR-0124): compliance checks and certificates.
 */

beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    Storage::fake('local');
    Carbon::setTestNow(Carbon::parse('2027-02-01 07:30', 'Africa/Johannesburg'));
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->origin = 'http://'.$this->ws->host();
    $this->co = $this->ws->companyId('Ekasi iT Solutions');
    $this->manager = $this->ws->addMember('company_admin', 'Ekasi iT Solutions');
    $this->naledi = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    actAs($this->ws, $this->ws->owner);
    api('PUT', "companies/{$this->co}/modules/compliance", ['on' => true])->assertOk();
    actAs($this->ws, $this->manager);
});

afterEach(fn () => Carbon::setTestNow());

it('starts from a ready-made check, and a failed item on the phone becomes a job to fix it', function (): void {
    $fridge = api('POST', 'compliance/checklists', ['company_id' => $this->co, 'from' => 'fridge-temps', 'assignee_id' => $this->naledi->id])->assertCreated()->json('data');
    expect($fridge)->toMatchArray(['name' => 'Fridge and freezer temperatures', 'place' => 'Kitchen', 'every' => 'day', 'next_due_on' => '2027-02-01', 'owner' => $this->manager->name])
        ->and(count($fridge['items']))->toBe(3);

    actAs($this->ws, $this->naledi);
    $due = api('GET', "compliance/due?company_id={$this->co}")->assertOk()->json('data');
    expect(array_column($due, 'name'))->toBe(['Fridge and freezer temperatures']);

    api('POST', "compliance/checklists/{$fridge['id']}/runs", ['answers' => ['fridge' => ['answer' => 4]]])->assertUnprocessable()->assertJsonValidationErrors('answers.freezer');
    $photo = api('POST', 'compliance/photos', ['company_id' => $this->co, 'file' => UploadedFile::fake()->image('fridge.jpg')])->assertCreated()->json('data.photo');
    $run = api('POST', "compliance/checklists/{$fridge['id']}/runs", ['client_ref' => 'phone-1', 'answers' => [
        'fridge' => ['answer' => 8.5, 'note' => 'Door left open after delivery', 'photo' => $photo], 'freezer' => ['answer' => -20], 'seals' => ['answer' => 'yes']]])
        ->assertCreated()->json('data');
    expect($run)->toMatchArray(['status' => 'done', 'failed' => 1, 'done_by' => $this->naledi->name])
        ->and($run['jobs'][0]['title'])->toBe('Fix: Fridge temperature (Fridge and freezer temperatures, Kitchen)')
        ->and($run['results'][0]['ok'])->toBeFalse()->and($run['results'][0]['photo'])->toContain('/compliance/file');
    $job = $this->ws->within(fn () => DB::table('work_jobs')->where('id', $run['jobs'][0]['id'])->first());
    expect($job->owner_id)->toBe($this->manager->id)->and($job->priority)->toBe('high');
    Notification::assertSentTo($this->manager, ComplianceNews::class, fn ($n) => $n->sentence() === 'Fridge and freezer temperatures: 1 thing needs fixing. A job was made for each.');

    // The phone sends it again: no second record; it's done for today and due tomorrow.
    api('POST', "compliance/checklists/{$fridge['id']}/runs", ['client_ref' => 'phone-1', 'answers' => ['fridge' => ['answer' => 3]]])->assertCreated()->assertJsonPath('data.id', $run['id']);
    expect(api('GET', "compliance/due?company_id={$this->co}")->json('data'))->toBe([]);

    actAs($this->ws, $this->manager);
    expect(api('GET', "compliance/overview?company_id={$this->co}")->json('data'))->toMatchArray(['on_time_pct' => 100, 'open_fixes' => 1, 'due_now' => 0]);
});

it('records a check nobody did as missed, by itself, and tells the owner', function (): void {
    $fire = api('POST', 'compliance/checklists', ['company_id' => $this->co, 'from' => 'fire-equipment'])->json('data');
    $daily = api('POST', 'compliance/checklists', ['company_id' => $this->co, 'name' => 'Opening', 'every' => 'day',
        'items' => [['label' => 'Alarm off and doors open', 'type' => 'yes_no']]])->json('data');

    Carbon::setTestNow(Carbon::parse('2027-02-04 06:20', 'Africa/Johannesburg'));
    Artisan::call('compliance:due');
    $runs = api('GET', "compliance/runs?company_id={$this->co}")->json('data');
    expect(collect($runs)->where('checklist', 'Opening')->pluck('due_on')->all())->toBe(['2027-02-03', '2027-02-02', '2027-02-01'])
        ->and(collect($runs)->where('checklist', 'Fire equipment')->count())->toBe(0); // monthly: still open until 28 Feb
    Notification::assertSentTo($this->manager, ComplianceNews::class, fn ($n) => $n->sentence() === 'Missed: Opening (3 times). Nobody did it in time.');
    expect(api('GET', "compliance/overview?company_id={$this->co}")->json('data'))->toMatchArray(['on_time_pct' => 0, 'missed_30' => 3]);
    expect(collect(api('GET', "compliance/due?company_id={$this->co}")->json('data'))->firstWhere('id', $fire['id']))->toMatchArray(['late' => true, 'until' => '2027-02-28']);
});

it('makes a job before a certificate expires, with reminders, and starts again when it’s renewed', function (): void {
    $coc = api('POST', 'compliance/certificates', ['company_id' => $this->co, 'kind' => 'electrical_coc', 'reference' => 'COC-88123', 'issued_on' => '2025-04-15',
        'expires_on' => '2027-03-31', 'alert_days' => 60])->assertCreated()->json('data');
    expect($coc)->toMatchArray(['name' => 'Electrical certificate of compliance', 'state' => 'renew', 'days_left' => 58]);
    $job = $this->ws->within(fn () => DB::table('work_jobs')->where('id', $coc['job_id'])->value('title'));
    expect($job)->toBe('Renew: Electrical certificate of compliance');
    Notification::assertSentTo($this->manager, ComplianceNews::class, fn ($n) => $n->kind === 'cert_due');

    Carbon::setTestNow(Carbon::parse('2027-03-17 06:20', 'Africa/Johannesburg'));
    Artisan::call('compliance:due');
    expect(Notification::sent($this->manager, ComplianceNews::class)->count())->toBe(2);

    $renewed = api('PATCH', "compliance/certificates/{$coc['id']}", ['company_id' => $this->co, 'issued_on' => '2027-03-16', 'expires_on' => '2029-03-15'])->assertOk()->json('data');
    expect($renewed)->toMatchArray(['state' => 'ok', 'job_id' => null]);
    expect(api('GET', "jobs/{$coc['job_id']}")->json('data.status_category'))->toBe('done');
    $file = $this->post($this->ws->url("compliance/certificates/{$coc['id']}/file"), ['file' => UploadedFile::fake()->create('coc.pdf', 100, 'application/pdf')],
        ['Origin' => $this->origin, 'Accept' => 'application/json'])->assertOk()->json('data.file');
    $this->withHeader('Origin', $this->origin)->get($file['url'])->assertOk();
});

it('keeps checks to the people allowed, and to each workspace', function (): void {
    $c = api('POST', 'compliance/checklists', ['company_id' => $this->co, 'from' => 'first-aid'])->json('data');
    actAs($this->ws, $this->naledi);
    api('POST', 'compliance/checklists', ['company_id' => $this->co, 'from' => 'first-aid'])->assertForbidden();
    api('GET', "compliance/overview?company_id={$this->co}")->assertForbidden();
    api('POST', "compliance/checklists/{$c['id']}/runs", ['answers' => ['stocked' => ['answer' => 'yes'], 'first_aider' => ['answer' => 'na']]])->assertCreated();
    api('POST', "compliance/checklists/{$c['id']}/runs", ['answers' => ['stocked' => ['answer' => 'yes'], 'first_aider' => ['answer' => 'yes']]])->assertStatus(409);

    $other = Workspace::create('Other Group', ['Other Co']);
    actAs($other, $other->owner);
    $oco = $other->companyId('Other Co');
    $this->withHeader('Origin', 'http://'.$other->host())->putJson($other->url("companies/{$oco}/modules/compliance"), ['on' => true])->assertOk();
    $this->withHeader('Origin', 'http://'.$other->host())->postJson($other->url("compliance/checklists/{$c['id']}/runs"), ['answers' => ['stocked' => ['answer' => 'yes']]])->assertNotFound();
    $other->within(fn () => expect(DB::table('compliance_checklists')->count() + DB::table('compliance_runs')->count())->toBe(0));
});
