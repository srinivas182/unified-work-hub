<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * Sprint 53C (ADR-0146): numbers on the industry and people pages.
 */
beforeEach(function (): void {
    Notification::fake();
    $this->travelTo('2026-12-24 10:00:00');
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    actAs($this->ws, $this->ws->owner);
    foreach (['property', 'delivery', 'field', 'bookings', 'assets', 'devices', 'compliance', 'documents', 'leave', 'staff'] as $m) {
        api('PUT', "companies/{$this->ekasi}/modules/{$m}", ['on' => true]);
    }
});

it('answers for every industry and people page', function (string $page): void {
    actAs($this->ws, $this->ws->owner);
    $data = api('GET', "insights/{$page}?company_id={$this->ekasi}")->assertOk()->json('data');
    expect($data['kpis'])->toHaveCount(4)->and($data['kpis'][0])->toHaveKeys(['key', 'label', 'value', 'format', 'tone'])
        ->and($data['series']['points'])->toHaveCount(8);
})->with(['property', 'delivery', 'field', 'bookings', 'assets', 'devices', 'compliance', 'documents', 'leave', 'staff', 'keydates']);

it('counts people, newcomers and leavers by department, for people managers only', function (): void {
    actAs($this->ws, $this->ws->owner);
    foreach ([['Lerato Mokoena', 'Support', '2026-11-02'], ['Sipho Ndlovu', 'Support', '2025-03-01'], ['Thandi Dube', 'Sales', '2027-01-11']] as [$name, $dept, $start]) {
        api('POST', 'staff', ['company_id' => $this->ekasi, 'full_name' => $name, 'job_title' => 'Technician', 'department' => $dept, 'start_date' => $start])->assertCreated();
    }
    $data = api('GET', "insights/staff?company_id={$this->ekasi}")->assertOk()->json('data');
    expect(collect($data['kpis'])->pluck('value', 'key')->all())->toMatchArray(['people' => 2, 'joined' => 1, 'starting' => 1, 'leaving' => 0])
        ->and($data['breakdown']['items'])->toBe([['label' => 'Support', 'value' => 2]]);

    $tech = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    actAs($this->ws, $tech);
    api('GET', "insights/staff?company_id={$this->ekasi}")->assertForbidden();
    api('GET', "insights/leave?company_id={$this->ekasi}")->assertOk();
});

it('shows a driver their own week instead of the fleet’s papers', function (): void {
    $driver = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    actAs($this->ws, $driver);
    $keys = collect(api('GET', "insights/delivery?company_id={$this->ekasi}")->assertOk()->json('data.kpis'))->pluck('key')->all();
    expect($keys)->toContain('mine_done')->not->toContain('papers');

    actAs($this->ws, $this->ws->owner);
    expect(collect(api('GET', "insights/delivery?company_id={$this->ekasi}")->json('data.kpis'))->pluck('key')->all())->toContain('papers');
});

it('keeps guests and other workspaces out', function (): void {
    $guest = $this->ws->addMember('guest', 'Ekasi iT Solutions');
    actAs($this->ws, $guest);
    api('GET', "insights/property?company_id={$this->ekasi}")->assertForbidden();
    api('GET', "insights/documents?company_id={$this->ekasi}")->assertForbidden();

    $other = Workspace::create('Other Group');
    $this->ws = $other;
    $this->origin = 'http://'.$other->host();
    actAs($other, $other->owner);
    api('GET', "insights/compliance?company_id={$this->ekasi}")->assertForbidden();
});
