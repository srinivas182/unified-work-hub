<?php

declare(strict_types=1);

use App\Modules\Time\Events\TimesheetApproved;
use App\Modules\Time\Notifications\TimeNews;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * Sprint 24B (ADR-0055): timesheets. A timer on the phone or web, a weekly
 * grid, sending the week for approval, the team's week and reminders.
 */
beforeEach(function (): void {
    Notification::fake();
    // Wednesday 13 January 2027, 10:00 in Johannesburg.
    Carbon::setTestNow(Carbon::parse('2027-01-13 10:00', 'Africa/Johannesburg'));
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->julo = $this->ws->companyId('Julocode');
    $this->boss = $this->ws->addMember('company_owner', 'Ekasi iT Solutions');
    $this->lead = $this->ws->addMember('supervisor', 'Ekasi iT Solutions');
    $this->tech = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->other = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->dev = $this->ws->addMember('staff', 'Julocode');
    actAs($this->ws, $this->boss);
    $client = api('POST', 'clients', ['name' => 'Soweto Primary', 'emails' => ['office@sowetoprimary.co.za'], 'home_company_id' => $this->ekasi])->assertCreated()->json('data.id');
    $this->clientJob = api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Campus Wi-Fi', 'client_id' => $client])->assertCreated()->json('data.id');
    $this->internal = api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Tidy the store room'])->assertCreated()->json('data.id');
    actAs($this->ws, $this->tech);
});

afterEach(fn () => Carbon::setTestNow());

function row(array $week, ?string $jobId): ?array
{
    return collect($week['rows'])->first(fn (array $r): bool => ($r['job']['id'] ?? null) === $jobId);
}

it('runs a timer on a job: client work is billable, starting another stops the first, and it says so', function (): void {
    $r = api('POST', 'time/timer/start', ['company_id' => $this->ekasi, 'job_id' => $this->clientJob])->assertCreated()->json('data');
    expect($r['running'])->toMatchArray(['billable' => true, 'elapsed_minutes' => 0])->and($r['stopped'])->toBeNull();

    Carbon::setTestNow(Carbon::now()->addMinutes(95));
    expect(api('GET', 'time/timer')->json('data.elapsed_minutes'))->toBe(95);
    $r = api('POST', 'time/timer/start', ['company_id' => $this->ekasi, 'job_id' => $this->internal, 'note' => 'Shelving'])->assertCreated()->json('data');
    expect($r['stopped'])->toMatchArray(['minutes' => 95, 'billable' => true, 'running' => false])
        ->and($r['running']['billable'])->toBeFalse();

    Carbon::setTestNow(Carbon::now()->addMinutes(30));
    api('POST', 'time/timer/stop')->assertOk()->assertJsonPath('data.minutes', 30);
    api('POST', 'time/timer/stop')->assertStatus(409)->assertJsonPath('type', fn ($t) => str_ends_with($t, 'no_timer'));

    $week = api('GET', "time/week?company_id={$this->ekasi}")->assertOk()->json('data');
    expect($week['week_start'])->toBe('2027-01-11')->and($week['total'])->toBe(125)
        ->and(row($week, $this->clientJob))->toMatchArray(['billable' => true, 'days' => [0, 0, 95, 0, 0, 0, 0]])
        ->and(row($week, $this->internal)['notes'])->toBe(['Shelving']);
    expect(api('GET', "time/jobs/{$this->clientJob}")->json('data'))->toMatchArray(['total' => 95, 'billable' => 95, 'everyone' => false]);
});

it('catches a forgotten timer and asks when you stopped', function (): void {
    api('POST', 'time/timer/start', ['company_id' => $this->ekasi, 'job_id' => $this->clientJob])->assertCreated();
    Carbon::setTestNow(Carbon::now()->addHours(11));
    expect(api('GET', 'time/timer')->json('data.long'))->toBeTrue();
    api('POST', 'time/timer/start', ['company_id' => $this->ekasi])->assertStatus(409)->assertJsonPath('type', fn ($t) => str_ends_with($t, 'long_timer'));
    api('POST', 'time/timer/stop', ['ended_at' => '2027-01-13T09:00:00+02:00'])->assertUnprocessable(); // before it started
    api('POST', 'time/timer/stop', ['ended_at' => '2027-01-13T16:30:00+02:00'])->assertOk()->assertJsonPath('data.minutes', 390);
});

it('fills the weekly grid: cells replace, zero clears, and impossible days are refused', function (): void {
    $cell = fn (string $date, ?string $job, int $m) => api('PUT', 'time/week/cell', ['company_id' => $this->ekasi, 'date' => $date, 'job_id' => $job, 'minutes' => $m]);
    $cell('2027-01-11', $this->clientJob, 90)->assertOk();
    $cell('2027-01-11', $this->clientJob, 120)->assertOk();
    $week = $cell('2027-01-12', null, 60)->assertOk()->json('data');
    expect(row($week, $this->clientJob)['days'])->toBe([120, 0, 0, 0, 0, 0, 0])->and(row($week, null)['total'])->toBe(60)
        ->and($week['totals'])->toBe([120, 60, 0, 0, 0, 0, 0]);
    expect(row($cell('2027-01-12', null, 0)->json('data'), null))->toBeNull();

    $cell('2027-01-14', $this->clientJob, 60)->assertUnprocessable(); // tomorrow
    $cell('2027-01-11', $this->internal, 1400)->assertUnprocessable(); // over 24 hours with the 2h already there
    actAs($this->ws, $this->dev);
    $juloJob = api('POST', 'jobs', ['company_id' => $this->julo, 'title' => 'App screens'])->json('data.id');
    actAs($this->ws, $this->tech);
    $cell('2027-01-11', $juloJob, 60)->assertUnprocessable();

    // Row billable switch, and next week suggests last week's jobs as empty rows.
    $week = api('PUT', 'time/week/billable', ['company_id' => $this->ekasi, 'week' => '2027-01-11', 'job_id' => $this->clientJob, 'billable' => false])->json('data');
    expect(row($week, $this->clientJob)['billable'])->toBeFalse();
    Carbon::setTestNow(Carbon::parse('2027-01-19 09:00', 'Africa/Johannesburg'));
    expect(array_column(api('GET', "time/week?company_id={$this->ekasi}")->json('data.suggested'), 'id'))->toBe([$this->clientJob]);
});

it('sends the week for approval, locks it, and unlocks it when sent back', function (): void {
    Event::fake([TimesheetApproved::class]);
    api('POST', 'time/week/submit', ['company_id' => $this->ekasi, 'week' => '2027-01-11'])->assertUnprocessable(); // nothing logged
    api('PUT', 'time/week/cell', ['company_id' => $this->ekasi, 'date' => '2027-01-11', 'job_id' => $this->clientJob, 'minutes' => 480])->assertOk();
    $week = api('POST', 'time/week/submit', ['company_id' => $this->ekasi, 'week' => '2027-01-11'])->assertOk()->json('data');
    expect($week['sheet']['status'])->toBe('submitted')->and($week['locked'])->toBeTrue();
    api('PUT', 'time/week/cell', ['company_id' => $this->ekasi, 'date' => '2027-01-12', 'job_id' => $this->clientJob, 'minutes' => 60])->assertStatus(409);
    api('POST', 'time/timer/start', ['company_id' => $this->ekasi])->assertStatus(409);

    actAs($this->ws, $this->boss);
    $approval = collect(api('GET', 'approvals')->json('data'))->firstWhere('subject_type', 'timesheet');
    expect($approval['title'])->toContain('week of 11 Jan (8h)');
    api('POST', "approvals/{$approval['id']}/decide", ['decision' => 'reject', 'comment' => 'Split travel time out'])->assertOk();
    Notification::assertSentTo($this->tech, TimeNews::class, fn (TimeNews $n) => $n->kind === 'returned');

    actAs($this->ws, $this->tech);
    expect(api('GET', "time/week?company_id={$this->ekasi}&week=2027-01-11")->json('data.sheet.status'))->toBe('returned');
    api('PUT', 'time/week/cell', ['company_id' => $this->ekasi, 'date' => '2027-01-11', 'job_id' => $this->clientJob, 'minutes' => 420])->assertOk();
    api('POST', 'time/week/submit', ['company_id' => $this->ekasi, 'week' => '2027-01-11'])->assertOk();
    actAs($this->ws, $this->boss);
    $approval = collect(api('GET', 'approvals')->json('data'))->first(fn ($a) => $a['subject_type'] === 'timesheet' && $a['status'] === 'pending');
    api('POST', "approvals/{$approval['id']}/decide", ['decision' => 'approve'])->assertOk();
    Event::assertDispatched(TimesheetApproved::class, fn (TimesheetApproved $e) => $e->totalMinutes === 420 && $e->weekStart === '2027-01-11');
});

it('shows the team’s week to supervisors and reminds only people who haven’t sent', function (): void {
    api('PUT', 'time/week/cell', ['company_id' => $this->ekasi, 'date' => '2027-01-11', 'job_id' => $this->clientJob, 'minutes' => 300])->assertOk();
    api('POST', 'time/week/submit', ['company_id' => $this->ekasi, 'week' => '2027-01-11'])->assertOk();
    api('GET', "time/team?company_id={$this->ekasi}")->assertForbidden();

    actAs($this->ws, $this->lead);
    $team = api('GET', "time/team?company_id={$this->ekasi}&week=2027-01-11")->assertOk()->json('data.people');
    $mine = collect($team)->firstWhere('user.id', $this->tech->id);
    expect($mine)->toMatchArray(['total' => 300, 'billable' => 300, 'status' => 'submitted'])
        ->and(collect($team)->firstWhere('user.id', $this->other->id)['total'])->toBe(0)
        ->and(collect($team)->pluck('user.id'))->not->toContain($this->dev->id);
    expect(api('POST', 'time/team/remind', ['company_id' => $this->ekasi, 'week' => '2027-01-11', 'user_ids' => [$this->tech->id, $this->other->id, $this->dev->id]])->json('data.reminded'))->toBe(1);
    Notification::assertSentTo($this->other, TimeNews::class, fn (TimeNews $n) => $n->kind === 'reminder');
    Notification::assertNotSentTo($this->dev, TimeNews::class);
    expect(api('GET', "time/jobs/{$this->clientJob}")->json('data'))->toMatchArray(['total' => 300, 'everyone' => true]);
});

it('keeps time to its company and workspace', function (): void {
    $entry = api('POST', 'time/entries', ['company_id' => $this->ekasi, 'date' => '2027-01-13', 'job_id' => $this->clientJob, 'minutes' => 45, 'note' => 'Patch panel'])->assertCreated()->json('data');
    expect($entry)->toMatchArray(['minutes' => 45, 'billable' => true, 'source' => 'phone']);

    actAs($this->ws, $this->other);
    api('PATCH', "time/entries/{$entry['id']}", ['minutes' => 600])->assertNotFound();
    api('DELETE', "time/entries/{$entry['id']}")->assertNotFound();
    expect(api('GET', "time/jobs/{$this->clientJob}")->json('data.total'))->toBe(0);

    actAs($this->ws, $this->dev);
    api('GET', "time/week?company_id={$this->ekasi}")->assertForbidden();
    api('POST', 'time/timer/start', ['company_id' => $this->ekasi])->assertForbidden();

    $other = Workspace::create('Other Group', ['Other Co']);
    actAs($other, $other->addMember('company_owner', 'Other Co'));
    $this->withHeader('Origin', 'http://'.$other->host())->getJson('http://'.$other->host()."/api/v1/time/week?company_id={$this->ekasi}")->assertForbidden();
    $this->withHeader('Origin', 'http://'.$other->host())->deleteJson('http://'.$other->host()."/api/v1/time/entries/{$entry['id']}")->assertNotFound();
});
