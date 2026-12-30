<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * Sprint 25A (ADR-0058): the service desk. Tickets with reply and fix time
 * targets on a live board; a ticket becomes a job and is fixed when the job is.
 */
beforeEach(function (): void {
    Notification::fake();
    $this->travelTo(CarbonImmutable::parse('2027-03-01 08:00', 'Africa/Johannesburg')); // a Monday
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->owner = $this->ws->addMember('company_owner', 'Ekasi iT Solutions');
    $this->agent = $this->ws->addMember('supervisor', 'Ekasi iT Solutions');
    $this->dev = $this->ws->addMember('staff', 'Julocode');
    actAs($this->ws, $this->owner);
    $this->client = api('POST', 'clients', ['name' => 'Orlando Clinic', 'emails' => ['thandi@clinic.example'], 'home_company_id' => $this->ekasi])->json('data.id');
});

function deskCard(array $board, string $id): ?array
{
    foreach ($board['columns'] as $col) {
        foreach ($col['tickets'] as $t) {
            if ($t['id'] === $id) {
                return $t + ['column' => $col['key']];
            }
        }
    }

    return null;
}

it('is turned on once by an owner with reply and fix targets by priority', function (): void {
    actAs($this->ws, $this->agent);
    expect(api('GET', "desk/board?company_id={$this->ekasi}")->json('data'))->toMatchArray(['enabled' => false, 'can_setup' => false]);
    api('POST', 'desk/setup', ['company_id' => $this->ekasi])->assertForbidden();
    api('POST', 'desk/tickets', ['company_id' => $this->ekasi, 'title' => 'Printer'])->assertStatus(409);

    actAs($this->ws, $this->owner);
    $board = api('POST', 'desk/setup', ['company_id' => $this->ekasi])->assertOk()->json('data');
    expect($board['enabled'])->toBeTrue()->and(array_column($board['columns'], 'key'))->toBe(['new', 'open', 'waiting', 'on_job', 'fixed']);
    api('POST', 'desk/setup', ['company_id' => $this->ekasi])->assertOk(); // once only
    $rules = collect(api('GET', 'time-targets/rules')->json('data'))->where('job_type', 'support_ticket');
    expect($rules)->toHaveCount(4)->and($rules->firstWhere('priority', 'urgent'))->toMatchArray(['respond_minutes' => 60, 'resolve_minutes' => 240]);
});

it('counts down reply and fix times, stops the reply on the first move and pauses while waiting', function (): void {
    api('POST', 'desk/setup', ['company_id' => $this->ekasi])->assertOk();
    actAs($this->ws, $this->agent);
    $t = api('POST', 'desk/tickets', ['company_id' => $this->ekasi, 'title' => 'Printer keeps jamming', 'priority' => 'urgent', 'channel' => 'phone',
        'requester_name' => 'Thandi', 'requester_email' => 'thandi@clinic.example'])->assertCreated()->json('data');
    expect($t['ticket'])->toMatchArray(['channel' => 'phone', 'requester' => ['name' => 'Thandi', 'email' => 'thandi@clinic.example', 'phone' => null]])
        ->and(array_column($t['ticket']['clocks'], 'kind'))->toBe(['respond', 'resolve']);

    $card = deskCard(api('GET', "desk/board?company_id={$this->ekasi}")->json('data'), $t['job_id']);
    expect($card)->toMatchArray(['column' => 'new', 'priority' => 'urgent', 'client' => 'Orlando Clinic', 'requester' => 'Thandi', 'stage' => 'on_track']);

    $this->travelTo(CarbonImmutable::parse('2027-03-01 09:30', 'Africa/Johannesburg'));
    $board = api('GET', "desk/board?company_id={$this->ekasi}")->json('data');
    expect(deskCard($board, $t['job_id'])['stage'])->toBe('over')->and($board['counts'])->toMatchArray(['open' => 1, 'late' => 1, 'unassigned' => 1]);

    api('PATCH', "jobs/{$t['job_id']}", ['status' => 'open'])->assertOk();
    $clocks = collect(api('GET', "desk/tickets/{$t['job_id']}")->json('data.ticket.clocks'))->keyBy('kind');
    expect($clocks['respond']['stage'])->toBe('missed')->and($clocks['resolve']['paused'])->toBeFalse();

    api('PATCH', "jobs/{$t['job_id']}", ['status' => 'waiting'])->assertOk();
    $this->travelTo(CarbonImmutable::parse('2027-03-01 15:00', 'Africa/Johannesburg'));
    $resolve = collect(api('GET', "desk/tickets/{$t['job_id']}")->json('data.ticket.clocks'))->firstWhere('kind', 'resolve');
    expect($resolve['paused'])->toBeTrue()->and($resolve['used_minutes'])->toBe(90);
    expect(api('GET', "desk/board?company_id={$this->ekasi}&filter=mine")->json('data.counts.open'))->toBe(0);
});

it('starts the fix clock again when a fixed ticket is moved back (tester observation)', function (): void {
    api('POST', 'desk/setup', ['company_id' => $this->ekasi])->assertOk();
    actAs($this->ws, $this->agent);
    $t = api('POST', 'desk/tickets', ['company_id' => $this->ekasi, 'title' => 'System is not working properly', 'priority' => 'high', 'channel' => 'phone'])
        ->assertCreated()->json('data');
    api('PATCH', "jobs/{$t['job_id']}", ['status' => 'open'])->assertOk();
    $this->travelTo(CarbonImmutable::parse('2027-03-01 09:00', 'Africa/Johannesburg'));
    api('PATCH', "jobs/{$t['job_id']}", ['status' => 'fixed'])->assertOk();
    $resolve = fn (): array => collect(api('GET', "desk/tickets/{$t['job_id']}")->json('data.ticket.clocks'))->firstWhere('kind', 'resolve');
    expect($resolve())->toMatchArray(['stage' => 'met', 'used_minutes' => 60])->and($resolve()['stopped_at'])->not->toBeNull();

    // Moved back to "Working on it": no longer "Fix: on time"; the hour already used still counts.
    $this->travelTo(CarbonImmutable::parse('2027-03-01 10:00', 'Africa/Johannesburg'));
    api('PATCH', "jobs/{$t['job_id']}", ['status' => 'open'])->assertOk();
    expect($resolve())->toMatchArray(['stopped_at' => null, 'paused' => false, 'used_minutes' => 60]);
    $card = deskCard(api('GET', "desk/board?company_id={$this->ekasi}")->json('data'), $t['job_id']);
    expect($card['column'])->toBe('open')->and(collect($card['clocks'])->firstWhere('kind', 'resolve')['stopped_at'])->toBeNull();

    // To "Waiting on the client": paused, and the reply clock stays done.
    api('PATCH', "jobs/{$t['job_id']}", ['status' => 'waiting'])->assertOk();
    $clocks = collect(api('GET', "desk/tickets/{$t['job_id']}")->json('data.ticket.clocks'))->keyBy('kind');
    expect($clocks['resolve']['paused'])->toBeTrue()->and($clocks['respond']['stopped_at'])->not->toBeNull();
});

it('makes a job from a ticket and marks the ticket fixed when the job is done', function (): void {
    api('POST', 'desk/setup', ['company_id' => $this->ekasi])->assertOk();
    actAs($this->ws, $this->agent);
    $t = api('POST', 'desk/tickets', ['company_id' => $this->ekasi, 'title' => 'No Wi-Fi in the hall', 'client_id' => $this->client, 'owner_id' => $this->agent->id])->json('data');
    $d = api('POST', "desk/tickets/{$t['job_id']}/job", ['title' => 'Replace the hall access point'])->assertCreated()->json('data');
    expect($d['ticket']['work_job'])->toMatchArray(['title' => 'Replace the hall access point', 'open' => true])->and($d['ticket']['can_make_job'])->toBeFalse();
    api('POST', "desk/tickets/{$t['job_id']}/job")->assertStatus(409);

    $job = api('GET', "jobs/{$d['ticket']['work_job']['id']}")->json('data');
    expect($job['client_id'] ?? $this->client)->toBe($this->client);
    expect(deskCard(api('GET', "desk/board?company_id={$this->ekasi}")->json('data'), $t['job_id'])['column'])->toBe('on_job');
    $resolve = collect(api('GET', "desk/tickets/{$t['job_id']}")->json('data.ticket.clocks'))->firstWhere('kind', 'resolve');
    expect($resolve['paused'])->toBeTrue();

    api('PATCH', "jobs/{$job['id']}", ['status' => 'done'])->assertOk();
    expect(api('GET', "jobs/{$t['job_id']}")->json('data.status'))->toBe('fixed');
    expect(collect(api('GET', "desk/tickets/{$t['job_id']}")->json('data.ticket.clocks'))->firstWhere('kind', 'resolve')['stage'])->toBe('met');
});

it('answers a mistyped company with a message, not a server error', function (): void {
    api('GET', 'desk/board?company_id=X')->assertStatus(422)->assertJsonPath('errors.company_id.0', fn (string $m): bool => $m !== '');
});

it('keeps tickets to their company and workspace', function (): void {
    api('POST', 'desk/setup', ['company_id' => $this->ekasi])->assertOk();
    $t = api('POST', 'desk/tickets', ['company_id' => $this->ekasi, 'title' => 'Server down', 'requester_phone' => '082 555 0101'])->json('data');

    actAs($this->ws, $this->dev);
    api('GET', "desk/tickets/{$t['job_id']}")->assertNotFound();
    api('POST', "desk/tickets/{$t['job_id']}/job")->assertNotFound();
    expect(api('GET', "desk/board?company_id={$this->ekasi}")->json('data.counts.open'))->toBe(0);
    api('POST', 'desk/tickets', ['company_id' => $this->ekasi, 'title' => 'Sneaky'])->assertForbidden();

    $other = Workspace::create('Other Group', ['Other Co']);
    actAs($other, $other->addMember('company_owner', 'Other Co'));
    $this->withHeader('Origin', 'http://'.$other->host())->getJson('http://'.$other->host()."/api/v1/desk/tickets/{$t['job_id']}")->assertNotFound();
});
