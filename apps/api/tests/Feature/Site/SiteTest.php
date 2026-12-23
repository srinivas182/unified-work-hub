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
 * Sprint 27B (ADR-0068): variations approved from a link, budgets and
 * invoices; daily site logs (sent once, also after a lost answer); snags
 * closed with a photo and signed off by the client; inspections whose failed
 * items become jobs.
 */
beforeEach(function (): void {
    Notification::fake();
    Storage::fake('local');
    Carbon::setTestNow(Carbon::parse('2027-01-13 10:00', 'Africa/Johannesburg'));
    $this->ws = Workspace::create('Zulu Builders', ['Zulu Builders', 'Zulu Plant Hire']);
    $this->origin = 'http://'.$this->ws->host();
    $this->co = $this->ws->companyId('Zulu Builders');
    $this->owner = $this->ws->addMember('company_owner', 'Zulu Builders');
    $this->foreman = $this->ws->addMember('supervisor', 'Zulu Builders');
    $this->hand = $this->ws->addMember('staff', 'Zulu Builders');
    $this->other = $this->ws->addMember('staff', 'Zulu Plant Hire');
    actAs($this->ws, $this->owner);
    $client = api('POST', 'clients', ['name' => 'Mrs Naidoo', 'emails' => ['naidoo@example.invalid'], 'home_company_id' => $this->co])->json('data.id');
    $this->job = api('POST', 'jobs', ['company_id' => $this->co, 'title' => 'Naidoo kitchen extension', 'client_id' => $client, 'owner_id' => $this->foreman->id])->json('data.id');
    api('PUT', "time/jobs/{$this->job}/budget", ['budget_minor' => 25_000_000])->assertOk();
    // Construction site starts switched off; the construction pack (or an owner) switches it on.
    api('PUT', "companies/{$this->co}/modules/site", ['on' => true])->assertOk();
});

afterEach(fn () => Carbon::setTestNow());

function multipart(string $path, array $data): TestResponse
{
    return test()->post(test()->ws->url($path), $data, ['Origin' => test()->origin, 'Accept' => 'application/json']);
}

it('sends a variation the client approves with one tap; the budget grows and it goes on an invoice', function (): void {
    actAs($this->ws, $this->foreman);
    $v = multipart("jobs/{$this->job}/variations", ['title' => 'Move the sink to the window wall', 'description' => 'Extra plumbing run and tiling.',
        'amount_minor' => 1_250_000, 'extra_days' => 2, 'photos' => [UploadedFile::fake()->image('wall.jpg')]])->assertCreated()->json('data');
    expect($v)->toMatchArray(['number' => 1, 'status' => 'draft'])->and($v['photos'])->toHaveCount(1);
    $sent = api('POST', "variations/{$v['id']}/send")->assertOk()->json('data');
    expect($sent['message'])->toContain('variation 1 on Naidoo kitchen extension')->toContain('R 12 500.00 excl. VAT')->toContain('/v/');
    $token = basename($sent['url']);

    $page = api('GET', "variation-links/{$token}")->assertOk()->json('data');
    expect($page)->toMatchArray(['number' => 1, 'amount_minor' => 1_250_000, 'extra_days' => 2, 'status' => 'sent', 'job' => 'Naidoo kitchen extension']);
    $this->get($page['photos'][0])->assertOk();
    api('POST', "variation-links/{$token}/decide", ['decision' => 'approve', 'name' => ''])->assertUnprocessable();
    api('POST', "variation-links/{$token}/decide", ['decision' => 'approve', 'name' => 'Priya Naidoo'])->assertOk()->assertJsonPath('data.status', 'approved');
    api('POST', "variation-links/{$token}/decide", ['decision' => 'decline', 'name' => 'Priya Naidoo', 'note' => 'Changed my mind'])->assertStatus(409);

    actAs($this->ws, $this->owner);
    expect(api('GET', "time/jobs/{$this->job}/cost")->json('data.budget.minor'))->toBe(26_250_000);
    $list = api('GET', "jobs/{$this->job}/variations")->json('data');
    expect($list)->toMatchArray(['approved_minor' => 1_250_000, 'unbilled' => 1])->and($list['variations'][0]['decided_by'])->toBe('Priya Naidoo');
    $inv = api('POST', "jobs/{$this->job}/variations/invoice")->assertCreated()->json('data');
    expect(api('GET', "billing/invoices/{$inv['invoice_id']}")->json('data.lines.0'))->toMatchArray(['description' => 'Variation 1: Move the sink to the window wall', 'unit_price_minor' => 1_250_000]);
    api('POST', "jobs/{$this->job}/variations/invoice")->assertUnprocessable();
});

it('fills a daily log with the crew from timesheets, and adds it once when the phone sends it twice', function (): void {
    actAs($this->ws, $this->hand);
    api('PUT', 'time/week/cell', ['company_id' => $this->co, 'date' => '2027-01-13', 'job_id' => $this->job, 'minutes' => 300])->assertOk();
    $ref = '0193f3b2-0000-7000-8000-000000000001';
    $body = ['weather' => 'rain', 'temp_c' => 18, 'deliveries' => '40 bags of cement', 'work_done' => 'Foundations poured on the east side', 'client_ref' => $ref];
    $log = multipart("jobs/{$this->job}/site-logs", $body + ['photos' => [UploadedFile::fake()->image('slab.jpg')]])->assertCreated()->json('data');
    expect($log)->toMatchArray(['weather' => 'rain', 'temp_c' => 18])->and($log['crew'][0])->toMatchArray(['user_id' => $this->hand->id, 'minutes' => 300]);
    multipart("jobs/{$this->job}/site-logs", $body)->assertCreated()->assertJsonPath('data.id', $log['id']);
    api('POST', "jobs/{$this->job}/site-logs", ['weather' => 'rain'])->assertUnprocessable()->assertJsonPath('errors.work_done.0', 'Say what was done today, or add a photo.');
    api('POST', "jobs/{$this->job}/site-logs", ['log_date' => '2027-01-20', 'work_done' => 'x'])->assertUnprocessable();
    expect(api('GET', "jobs/{$this->job}/site-logs")->json('data.logs'))->toHaveCount(1);
});

it('closes snags only with an after photo, and the client signs off once all are fixed', function (): void {
    actAs($this->ws, $this->foreman);
    $snag = multipart("jobs/{$this->job}/snags", ['title' => 'Chipped tile behind the sink', 'location' => 'Kitchen, east wall', 'assignee_id' => $this->hand->id,
        'photo' => UploadedFile::fake()->image('chip.jpg')])->assertCreated()->json('data');
    expect($snag)->toMatchArray(['number' => 1, 'status' => 'open'])->and($snag['assignee']['id'])->toBe($this->hand->id);
    $link = api('POST', "jobs/{$this->job}/snags/signoff")->assertCreated()->json('data');
    $token = basename($link['url']);
    api('POST', "snag-links/{$token}/sign", ['name' => 'Priya Naidoo'])->assertStatus(409)->assertJsonPath('title', 'Not finished yet');

    actAs($this->ws, $this->hand);
    api('POST', "snags/{$snag['id']}/fix")->assertUnprocessable()->assertJsonPath('errors.photo.0', 'Add a photo of it fixed.');
    multipart("snags/{$snag['id']}/fix", ['photo' => UploadedFile::fake()->image('fixed.jpg')])->assertOk()->assertJsonPath('data.status', 'fixed');

    $page = api('GET', "snag-links/{$token}")->assertOk()->json('data');
    expect($page['snags'][0])->toMatchArray(['title' => 'Chipped tile behind the sink', 'status' => 'fixed'])->and($page['snags'][0]['after'])->toContain('signature=');
    api('POST', "snag-links/{$token}/sign", ['name' => 'Priya Naidoo'])->assertOk()->assertJsonPath('data.signed.by', 'Priya Naidoo');
    actAs($this->ws, $this->owner);
    expect(api('GET', "jobs/{$this->job}/snags")->json('data.signed.by'))->toBe('Priya Naidoo');
});

it('turns failed inspection items into jobs, and needs a note for each failure', function (): void {
    actAs($this->ws, $this->foreman);
    $data = api('GET', "jobs/{$this->job}/inspections")->assertOk()->json('data');
    $checklist = collect($data['checklists'])->firstWhere('name', 'Daily toolbox talk');
    $results = array_map(fn (string $i): array => ['item' => $i, 'result' => 'pass'], $checklist['items']);
    $results[2] = ['item' => $checklist['items'][2], 'result' => 'fail'];
    api('POST', "jobs/{$this->job}/inspections", ['checklist_id' => $checklist['id'], 'results' => $results])->assertUnprocessable();
    $results[2]['note'] = 'Angle grinder guard missing';
    $i = api('POST', "jobs/{$this->job}/inspections", ['checklist_id' => $checklist['id'], 'results' => $results])->assertCreated()->json('data');
    expect($i['failed'])->toBe(1)->and($i['results'][2]['job_id'])->not->toBeNull();
    $job = api('GET', "jobs/{$i['results'][2]['job_id']}")->assertOk()->json('data');
    expect($job['title'])->toBe('Safety: Tools and machinery checked before use')->and($job['description'])->toContain('Angle grinder guard missing');
});

it('keeps the site to its company and workspace, and to people allowed', function (): void {
    actAs($this->ws, $this->hand);
    api('POST', "jobs/{$this->job}/variations", ['title' => 'More tiles', 'amount_minor' => 100])->assertForbidden();
    actAs($this->ws, $this->other);
    // Construction site is off at Zulu Plant Hire, and the job isn't theirs anyway.
    api('GET', "jobs/{$this->job}/variations")->assertForbidden();
    actAs($this->ws, $this->ws->owner);
    api('PUT', 'companies/'.$this->ws->companyId('Zulu Plant Hire').'/modules/site', ['on' => true])->assertOk();
    actAs($this->ws, $this->other);
    api('GET', "jobs/{$this->job}/site-logs")->assertNotFound();

    actAs($this->ws, $this->owner);
    api('PUT', "companies/{$this->co}/modules/site", ['on' => false])->assertOk();
    api('GET', "jobs/{$this->job}/snags")->assertForbidden();
    $other = Workspace::create('Other Group', ['Other Co']);
    $other->within(fn () => expect(DB::table('site_variations')->count() + DB::table('site_logs')->count())->toBe(0));
});

it('switches Construction site on when a company sets up from the construction pack', function (): void {
    actAs($this->ws, $this->ws->owner);
    $plant = $this->ws->companyId('Zulu Plant Hire');
    expect(api('GET', 'me')->json('data.modules_off')[$plant])->toContain('site');
    $plan = api('POST', 'setup/suggest', ['description' => 'We are builders doing renovations and extensions in Durban.', 'pack' => 'construction'])->assertOk()->json('data');
    expect($plan['not_included'])->toContain('Drawings');
    $done = api('POST', 'setup/apply', ['company_id' => $plant, 'pack' => 'construction', 'wording' => false, 'job_types' => [], 'workflows' => [], 'routing_words' => []])->assertOk()->json('data');
    expect(collect($done)->firstWhere('part', 'module')['text'])->toBe('Construction site switched on.')
        ->and(api('GET', 'me')->json('data.modules_off')[$plant])->not->toContain('site');
});
