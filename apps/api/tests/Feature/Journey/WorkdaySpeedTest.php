<?php

declare(strict_types=1);

require_once __DIR__.'/../Leave/helpers.php';

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Support\Workspace;

/*
 * Sprint 26D: a working day across the modules, through the real API, with a
 * speed budget. Every screen a person opens in the journey must answer fast;
 * the slowest one is named when it doesn't. (Load and soak tests run on
 * staging with infra/load; this guards against a slow change reaching it.)
 */
beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    Carbon::setTestNow('2027-01-04 08:00:00');
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->manager = $this->ws->addMember('supervisor', 'Ekasi iT Solutions');
    $this->thabo = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->nomsa = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    WorkdayTimings::$all = [];
});

afterEach(fn () => Carbon::setTestNow());

final class WorkdayTimings
{
    /** @var array<string, float> label => milliseconds */
    public static array $all = [];
}

/** A timed API call; the journey keeps every timing. */
function timed(string $label, string $method, string $path, array $body = []): TestResponse
{
    $start = hrtime(true);
    $r = api($method, $path, $body);
    WorkdayTimings::$all[$label] = (hrtime(true) - $start) / 1e6;

    return $r;
}

it('gets through a working day with every screen answering fast', function (): void {
    actAs($this->ws, $this->ws->owner);
    leaveRecord($this, $this->thabo->id, 'Thabo Khumalo', '2025-03-01', $this->manager->id);
    leaveRecord($this, $this->nomsa->id, 'Nomsa Mahlangu', '2024-07-01', $this->manager->id);

    // Morning: the supervisor plans the day.
    actAs($this->ws, $this->manager);
    timed('home', 'GET', 'dashboard?view=me')->assertOk();
    $job = timed('create a job', 'POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Router install: Vilakazi', 'owner_id' => $this->thabo->id])->assertCreated()->json('data.id');
    timed('add a task', 'POST', "jobs/{$job}/tasks", ['title' => 'Mount the router', 'owner_id' => $this->thabo->id, 'due_at' => '2027-01-12T15:00:00Z'])->assertCreated();
    timed('jobs board', 'GET', 'jobs/board')->assertOk();
    timed('calendar', 'GET', 'calendar/events?from=2027-01-04&to=2027-01-11')->assertOk();

    // The technician works the job and logs time, then asks for leave.
    actAs($this->ws, $this->thabo);
    timed('my tasks', 'GET', 'me/tasks')->assertOk();
    timed('open the job', 'GET', "jobs/{$job}")->assertOk();
    timed('start timer', 'POST', 'time/timer/start', ['company_id' => $this->ekasi, 'job_id' => $job])->assertCreated();
    Carbon::setTestNow('2027-01-04 10:30:00');
    timed('stop timer', 'POST', 'time/timer/stop')->assertSuccessful();
    timed('my week', 'GET', "time/week?company_id={$this->ekasi}")->assertOk();
    timed('my leave', 'GET', 'leave/me')->assertOk();
    $types = collect(api('GET', 'leave/me')->json('data.types'))->keyBy('kind');
    timed('count days', 'POST', 'leave/count', ['type_id' => $types['annual']['id'], 'from' => '2027-01-11', 'to' => '2027-01-15'])->assertOk();
    $leave = timed('ask for leave', 'POST', 'leave/requests', ['type_id' => $types['annual']['id'], 'from' => '2027-01-11', 'to' => '2027-01-15', 'cover_user_id' => $this->nomsa->id, 'hand_over' => true])
        ->assertCreated()->json('data');

    // The manager decides with the full picture.
    actAs($this->ws, $this->manager);
    timed('approvals', 'GET', 'approvals?show=all')->assertOk();
    timed('team leave', 'GET', "leave/requests?company_id={$this->ekasi}&scope=team")->assertOk();
    timed('approve', 'POST', "approvals/{$leave['approval_id']}/decide", ['decision' => 'approve'])->assertOk();
    timed("who's away", 'GET', "leave/month?company_id={$this->ekasi}&month=2027-01")->assertOk();
    timed('assign list', 'GET', "companies/{$this->ekasi}/assignable")->assertOk();
    timed('search', 'GET', 'search?q=Router')->assertOk();

    // The cover now owns the task; the owner checks the group and the modules.
    expect($this->ws->within(fn () => DB::table('work_job_tasks')->where('title', 'Mount the router')->value('owner_id')))->toBe($this->nomsa->id);
    actAs($this->ws, $this->ws->owner);
    timed('group dashboard', 'GET', 'dashboard?view=group')->assertOk();
    timed('modules', 'GET', "companies/{$this->ekasi}/modules")->assertOk();
    timed('audit log', 'GET', 'audit-events')->assertOk();

    // Budget: p95 under 400 ms and nothing over 1.5 s on the test database
    // (production adds the network but has warm caches and more cores).
    $times = array_values(WorkdayTimings::$all);
    sort($times);
    $p95 = $times[(int) ceil(0.95 * count($times)) - 1];
    arsort(WorkdayTimings::$all);
    $slowest = array_key_first(WorkdayTimings::$all);
    expect($p95)->toBeLessThan(400.0, sprintf('p95 %.0f ms; slowest: %s (%.0f ms)', $p95, $slowest, WorkdayTimings::$all[$slowest]))
        ->and(WorkdayTimings::$all[$slowest])->toBeLessThan(1500.0, sprintf('%s took %.0f ms', $slowest, WorkdayTimings::$all[$slowest]));
});
