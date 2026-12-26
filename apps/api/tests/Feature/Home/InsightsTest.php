<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * Sprint 53A (ADR-0146): the numbers at the top of each module's main page.
 */
beforeEach(function (): void {
    Notification::fake();
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->julocode = $this->ws->companyId('Julocode');
});

it('counts open, overdue and unassigned jobs, with a weekly trend and a priority split', function (): void {
    actAs($this->ws, $this->ws->owner);
    api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Router swap', 'priority' => 'urgent', 'due_at' => now()->subDay()->toIso8601String()])->assertCreated();
    api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Fibre check'])->assertCreated();
    api('POST', 'jobs', ['company_id' => $this->julocode, 'title' => 'App release'])->assertCreated();

    $all = api('GET', 'insights/work')->assertOk()->json('data');
    $kpis = collect($all['kpis'])->keyBy('key');
    expect($kpis['open']['value'])->toBe(3)
        ->and($kpis['overdue']['value'])->toBe(1)->and($kpis['overdue']['tone'])->toBe('bad')
        ->and($all['series']['points'])->toHaveCount(8)
        ->and(collect($all['breakdown']['items'])->firstWhere('label', 'Urgent')['value'])->toBe(1);

    $ekasi = collect(api('GET', "insights/work?company_id={$this->ekasi}")->assertOk()->json('data.kpis'))->keyBy('key');
    expect($ekasi['open']['value'])->toBe(2);
});

it('answers for every module that has numbers', function (string $module): void {
    actAs($this->ws, $this->ws->owner);
    $data = api('GET', "insights/{$module}?company_id={$this->ekasi}")->assertOk()->json('data');
    expect($data['kpis'])->not->toBeEmpty()
        ->and($data['kpis'][0])->toHaveKeys(['key', 'label', 'value', 'format', 'tone'])
        ->and($data['series']['points'])->toHaveCount(8);
})->with(['work', 'inbox', 'approvals', 'clients', 'desk', 'time']);

it('shows staff only their own hours, and the team’s hours to a manager', function (): void {
    $sipho = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $thandi = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $day = now('Africa/Johannesburg')->toDateString();
    actAs($this->ws, $sipho);
    api('POST', 'time/entries', ['company_id' => $this->ekasi, 'date' => $day, 'minutes' => 120, 'billable' => true])->assertCreated();
    actAs($this->ws, $thandi);
    api('POST', 'time/entries', ['company_id' => $this->ekasi, 'date' => $day, 'minutes' => 240, 'billable' => false])->assertCreated();

    actAs($this->ws, $sipho);
    $mine = collect(api('GET', "insights/time?company_id={$this->ekasi}")->assertOk()->json('data.kpis'))->keyBy('key');
    expect($mine['week']['value'])->toEqual(2.0)->and($mine['billable']['value'])->toBe(100);

    actAs($this->ws, $this->ws->owner);
    $team = api('GET', "insights/time?company_id={$this->ekasi}")->assertOk()->json('data');
    expect(collect($team['kpis'])->firstWhere('key', 'week')['value'])->toEqual(6.0)
        ->and($team['breakdown']['items'])->toHaveCount(2)
        ->and($team['breakdown']['items'][0]['label'])->not->toBe($thandi->id);
});

it('never counts another workspace’s work', function (): void {
    actAs($this->ws, $this->ws->owner);
    api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Router swap'])->assertCreated();

    $other = Workspace::create('Other Group');
    $this->ws = $other;
    $this->origin = 'http://'.$other->host();
    actAs($other, $other->owner);
    expect(collect(api('GET', 'insights/work')->assertOk()->json('data.kpis'))->firstWhere('key', 'open')['value'])->toBe(0)
        ->and(collect(api('GET', "insights/work?company_id={$this->ekasi}")->json('data.kpis'))->firstWhere('key', 'open')['value'])->toBe(0);
    api('GET', "insights/time?company_id={$this->ekasi}")->assertForbidden();
});

it('refuses unknown modules, switched-off modules and people without access', function (): void {
    actAs($this->ws, $this->ws->owner);
    api('GET', 'insights/nothing-here')->assertNotFound();
    api('GET', "insights/expenses?company_id={$this->ekasi}")->assertNotFound();

    $guest = $this->ws->addMember('guest', 'Ekasi iT Solutions');
    actAs($this->ws, $guest);
    api('GET', "insights/desk?company_id={$this->ekasi}")->assertForbidden();
    api('GET', "insights/time?company_id={$this->ekasi}")->assertForbidden();
    expect(collect(api('GET', "insights/work?company_id={$this->ekasi}")->assertOk()->json('data.kpis'))->firstWhere('key', 'open')['value'])->toBe(0);
});
