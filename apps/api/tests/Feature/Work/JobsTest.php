<?php

declare(strict_types=1);

use App\Modules\Identity\Models\Role;
use App\Modules\Work\Events\JobClosed;
use App\Modules\Work\Events\JobStatusChanged;
use App\Modules\Work\Models\Job;
use App\Modules\Work\Notifications\JobAssignedToYou;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Support\Workspace;

beforeEach(function (): void {
    Notification::fake();
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->julocode = $this->ws->companyId('Julocode');
    $this->tech = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->supervisor = $this->ws->addMember('supervisor', 'Ekasi iT Solutions');
});

function newJob(array $data = []): TestResponse
{
    return api('POST', 'jobs', [...['company_id' => test()->ekasi, 'title' => 'Printer offline at reception'], ...$data]);
}

it('creates jobs with a company number, an owner and the first status', function (): void {
    actAs($this->ws, $this->tech);

    $job = newJob(['priority' => 'high', 'due_at' => now()->addDay()->toIso8601String()])->assertCreated()->json('data');
    expect($job)->toMatchArray(['reference' => 'EKA-1', 'status' => 'to-do', 'status_name' => 'To do', 'status_category' => 'open', 'priority' => 'high'])
        ->and($job['owner']['id'])->toBe($this->tech->id)
        ->and($job['watching'])->toBeTrue()
        ->and($job['activity'][0]['type'])->toBe('created');
    expect(newJob()->json('data.reference'))->toBe('EKA-2');

    newJob(['company_id' => $this->julocode])->assertForbidden();
    newJob(['title' => 'x'])->assertUnprocessable();
});

it('numbers each company on its own', function (): void {
    $julo = $this->ws->addMember('staff', 'Julocode');
    actAs($this->ws, $julo);
    expect(newJob(['company_id' => $this->julocode])->json('data.reference'))->toBe('JUL-1');
});

it('moves jobs through statuses, records history and emits events', function (): void {
    Event::fake([JobStatusChanged::class, JobClosed::class]);
    actAs($this->ws, $this->tech);
    $id = newJob()->json('data.id');

    $job = api('PATCH', "jobs/{$id}", ['status' => 'in-progress'])->assertOk()->json('data');
    expect($job['status_category'])->toBe('active')->and(collect($job['activity'])->pluck('type'))->toContain('status');
    api('PATCH', "jobs/{$id}", ['status' => 'nonsense'])->assertUnprocessable();

    $done = api('PATCH', "jobs/{$id}", ['status' => 'done'])->assertOk()->json('data');
    expect($done['closed_at'])->not->toBeNull();
    Event::assertDispatched(JobStatusChanged::class, 2);
    Event::assertDispatchedTimes(JobClosed::class, 1);

    expect(api('PATCH', "jobs/{$id}", ['status' => 'to-do'])->json('data.closed_at'))->toBeNull();
});

it('lets supervisors give jobs to people in the company and tells them', function (): void {
    actAs($this->ws, $this->supervisor);
    $job = newJob(['owner_id' => $this->tech->id])->assertCreated()->json('data');
    expect($job['owner']['id'])->toBe($this->tech->id);
    Notification::assertSentTo($this->tech, JobAssignedToYou::class, fn ($n) => $n->reference === 'EKA-1');

    $juloPerson = $this->ws->addMember('staff', 'Julocode');
    api('PATCH', "jobs/{$job['id']}", ['owner_id' => $juloPerson->id])->assertUnprocessable();
    api('PATCH', "jobs/{$job['id']}", ['owner_id' => null])->assertOk()->assertJsonPath('data.owner', null);
});

it('lets staff change their own jobs but not give jobs away or change others’', function (): void {
    actAs($this->ws, $this->supervisor);
    $theirs = newJob()->json('data.id');

    actAs($this->ws, $this->tech);
    $mine = newJob()->json('data.id');
    api('PATCH', "jobs/{$mine}", ['title' => 'Printer fixed?'])->assertOk();
    api('PATCH', "jobs/{$mine}", ['owner_id' => $this->supervisor->id])->assertForbidden();
    newJob(['owner_id' => $this->supervisor->id])->assertForbidden();

    api('GET', "jobs/{$theirs}")->assertOk(); // staff see the company's jobs
    api('PATCH', "jobs/{$theirs}", ['title' => 'Mine now'])->assertForbidden();
});

it('shows a "see own jobs" role only its own jobs', function (): void {
    $roleId = $this->ws->within(fn () => Role::create(['company_id' => $this->ekasi, 'name' => 'Helper', 'base' => 'staff',
        'permissions' => ['work.job.view-own', 'work.job.create', 'work.job.update-own', 'work.comment.create']])->id);
    $helper = $this->ws->addCustomMember($roleId, 'Ekasi iT Solutions');

    actAs($this->ws, $this->supervisor);
    $other = newJob()->json('data.id');
    $given = newJob(['owner_id' => $helper->id])->json('data.id');

    actAs($this->ws, $helper);
    $own = newJob()->json('data.id');
    $ids = collect(api('GET', 'jobs')->assertOk()->json('data'))->pluck('id')->all();
    expect($ids)->toEqualCanonicalizing([$given, $own]);
    api('GET', "jobs/{$other}")->assertNotFound();
});

it('reads open=true from the phone app the same as open=1 (Sprint 53G)', function (): void {
    actAs($this->ws, $this->supervisor);
    newJob(['title' => 'Still open']);
    $done = newJob(['title' => 'Done one'])->json('data.id');
    api('PATCH', "jobs/{$done}", ['status' => 'done']);

    $titles = fn (string $query) => collect(api('GET', 'jobs?'.$query)->assertOk()->json('data'))->pluck('title')->all();
    expect($titles('owner=me&open=true&sort=due'))->toBe(['Still open'])
        ->and($titles('owner=me&open=false'))->toEqualCanonicalizing(['Still open', 'Done one']);
});

it('filters the list: mine, overdue, category, priority and text', function (): void {
    actAs($this->ws, $this->supervisor);
    newJob(['title' => 'Late install', 'due_at' => now()->subDay()->toIso8601String(), 'priority' => 'urgent']);
    newJob(['title' => 'For the tech', 'owner_id' => $this->tech->id]);
    $done = newJob(['title' => 'Finished thing'])->json('data.id');
    api('PATCH', "jobs/{$done}", ['status' => 'done']);

    $titles = fn (string $query) => collect(api('GET', 'jobs?'.$query)->assertOk()->json('data'))->pluck('title')->all();
    expect($titles('owner=me'))->toEqualCanonicalizing(['Late install', 'Finished thing'])
        ->and($titles('due=overdue'))->toBe(['Late install'])
        ->and($titles('category[]=done'))->toBe(['Finished thing'])
        ->and($titles('priority[]=urgent'))->toBe(['Late install'])
        ->and($titles('q=EKA-2'))->toBe(['For the tech'])
        ->and($titles('q=install'))->toBe(['Late install'])
        ->and($titles('open=1&owner=me'))->toBe(['Late install']);
    expect(api('GET', 'jobs?sort=due&per_page=1')->json('next_cursor'))->not->toBeNull();
});

it('shows a board by category, or by status for one job type', function (): void {
    actAs($this->ws, $this->supervisor);
    $a = newJob()->json('data');
    $b = newJob()->json('data.id');
    api('PATCH', "jobs/{$b}", ['status' => 'waiting']);

    $columns = collect(api('GET', 'jobs/board')->assertOk()->json('data.columns'))->keyBy('key');
    expect($columns->keys()->all())->toBe(['open', 'active', 'done'])
        ->and($columns['active']['jobs'])->toHaveCount(1);

    $byStatus = collect(api('GET', "jobs/board?company_id={$this->ekasi}&type={$a['job_type_id']}")->json('data.columns'))->keyBy('key');
    expect($byStatus->keys()->all())->toBe(['to-do', 'in-progress', 'waiting', 'done', 'cancelled'])
        ->and($byStatus['waiting']['jobs'][0]['id'])->toBe($b);
});

it('archives and restores jobs (supervisors only)', function (): void {
    actAs($this->ws, $this->tech);
    $id = newJob()->json('data.id');
    api('POST', "jobs/{$id}/archive")->assertForbidden();

    actAs($this->ws, $this->supervisor);
    api('POST', "jobs/{$id}/archive")->assertOk();
    expect(collect(api('GET', 'jobs')->json('data'))->pluck('id'))->not->toContain($id)
        ->and(collect(api('GET', 'jobs?archived=1')->json('data'))->pluck('id'))->toContain($id);
    api('POST', "jobs/{$id}/restore")->assertOk();
});

it('lets companies set up their own job types and statuses', function (): void {
    $admin = $this->ws->addMember('company_admin', 'Ekasi iT Solutions');
    actAs($this->ws, $admin);

    $statuses = [['key' => 'new', 'name' => 'New', 'category' => 'open'], ['key' => 'on-site', 'name' => 'On site', 'category' => 'active'], ['key' => 'fixed', 'name' => 'Fixed', 'category' => 'done']];
    $type = api('POST', 'job-types', ['company_id' => $this->ekasi, 'key' => 'site-visit', 'name' => 'Site visit', 'statuses' => $statuses, 'default_status' => 'new'])
        ->assertCreated()->json('data');
    api('POST', 'job-types', ['company_id' => $this->ekasi, 'key' => 'bad', 'name' => 'Bad', 'statuses' => [$statuses[0], $statuses[1]], 'default_status' => 'new'])
        ->assertUnprocessable()->assertJsonPath('errors.statuses.0', 'Add at least one status that means the job is done.');
    api('POST', 'job-types', ['key' => 'everywhere', 'name' => 'Everywhere', 'statuses' => $statuses, 'default_status' => 'new'])->assertForbidden();

    $job = newJob(['job_type_id' => $type['id']])->json('data');
    expect($job['status'])->toBe('new');
    api('PATCH', "jobs/{$job['id']}", ['status' => 'on-site'])->assertOk();

    api('PUT', "job-types/{$type['id']}", ['name' => 'Site visit', 'statuses' => [$statuses[0], $statuses[2]], 'default_status' => 'new'])->assertStatus(409);
    $renamed = $statuses;
    $renamed[1]['name'] = 'Technician on site';
    api('PUT', "job-types/{$type['id']}", ['name' => 'Site visit', 'statuses' => $renamed, 'default_status' => 'new'])->assertOk();
    expect(api('GET', "jobs/{$job['id']}")->json('data.status_name'))->toBe('Technician on site');

    $types = collect(api('GET', "companies/{$this->ekasi}/job-types")->json('data'))->pluck('key');
    expect($types)->toContain('job', 'site-visit');
    actAs($this->ws, $this->ws->addMember('staff', 'Julocode'));
    expect(collect(api('GET', "companies/{$this->julocode}/job-types")->json('data'))->pluck('key'))->not->toContain('site-visit');
});

it('saves personal views and lets supervisors share them with the company', function (): void {
    actAs($this->ws, $this->tech);
    api('POST', 'job-views', ['name' => 'My overdue', 'layout' => 'list', 'filters' => ['owner' => 'me', 'due' => 'overdue'], 'scope' => 'me'])->assertCreated();
    api('POST', 'job-views', ['name' => 'Team board', 'layout' => 'board', 'filters' => [], 'scope' => 'company', 'company_id' => $this->ekasi])->assertForbidden();

    actAs($this->ws, $this->supervisor);
    api('POST', 'job-views', ['name' => 'Team board', 'layout' => 'board', 'filters' => ['company_id' => $this->ekasi], 'scope' => 'company', 'company_id' => $this->ekasi])->assertCreated();

    actAs($this->ws, $this->tech);
    $views = collect(api('GET', 'job-views')->json('data'));
    expect($views->pluck('name')->all())->toBe(['My overdue', 'Team board'])
        ->and($views->firstWhere('name', 'Team board')['scope'])->toBe('company');
});

it('lists the people a job can be given to', function (): void {
    actAs($this->ws, $this->tech);
    $this->ws->addMember('guest_client', 'Ekasi iT Solutions');
    $names = collect(api('GET', "companies/{$this->ekasi}/assignable")->assertOk()->json('data'))->pluck('id');
    expect($names)->toContain($this->tech->id, $this->supervisor->id, $this->ws->owner->id)->toHaveCount(3);
    api('GET', "companies/{$this->julocode}/assignable")->assertForbidden();
});

it('never shows one group’s jobs to another', function (): void {
    actAs($this->ws, $this->tech);
    $id = newJob()->json('data.id');

    $other = Workspace::create('Other Group');
    actAs($other, $other->owner);
    $this->withHeader('Origin', 'http://'.$other->host())->getJson($other->url("jobs/{$id}"))->assertNotFound();
    expect($other->within(fn () => count(DB::select('select id from work_jobs'))))->toBe(0)
        ->and($other->within(fn () => Job::query()->count()))->toBe(0);
});

it('changes many jobs at once, skipping the ones you can’t change', function (): void {
    actAs($this->ws, $this->supervisor);
    $mine = [newJob()->json('data.id'), newJob(['title' => 'Router reboot'])->json('data.id')];
    actAs($this->ws, $this->ws->owner);
    $julo = api('POST', 'jobs', ['company_id' => $this->julocode, 'title' => 'App crash'])->json('data.id');

    actAs($this->ws, $this->supervisor);
    $result = api('PATCH', 'jobs/bulk', ['ids' => [...$mine, $julo], 'priority' => 'urgent', 'category' => 'active', 'owner_id' => $this->tech->id])
        ->assertOk()->json('data');
    expect($result['changed'])->toBe(2)
        ->and($result['skipped'])->toHaveCount(1)
        ->and($result['skipped'][0]['id'])->toBe($julo);
    $job = api('GET', "jobs/{$mine[0]}")->json('data');
    expect($job)->toMatchArray(['priority' => 'urgent', 'status_category' => 'active'])
        ->and($job['owner']['id'])->toBe($this->tech->id);
    api('PATCH', 'jobs/bulk', ['ids' => $mine])->assertUnprocessable();
});
