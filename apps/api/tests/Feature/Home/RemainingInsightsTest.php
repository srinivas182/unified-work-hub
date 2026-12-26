<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * Sprint 53D (ADR-0146): numbers on sales, projects, my work, workflows, fleet and help articles.
 */
beforeEach(function (): void {
    Notification::fake();
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    actAs($this->ws, $this->ws->owner);
    foreach (['sales', 'delivery', 'desk', 'workflows'] as $m) {
        api('PUT', "companies/{$this->ekasi}/modules/{$m}", ['on' => true]);
    }
});

it('answers for each remaining page', function (string $page): void {
    actAs($this->ws, $this->ws->owner);
    $data = api('GET', "insights/{$page}?company_id={$this->ekasi}")->assertOk()->json('data');
    expect($data['kpis'])->toHaveCount($page === 'my-work' ? 5 : 4)->and($data['kpis'][0])->toHaveKeys(['key', 'label', 'value', 'format', 'tone']);
})->with(['sales', 'projects', 'my-work', 'workflows', 'fleet', 'desk-articles']);

it('counts only my own jobs on my work', function (): void {
    $sipho = $this->ws->addMember('supervisor', 'Ekasi iT Solutions');
    actAs($this->ws, $this->ws->owner);
    api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Mine, late', 'owner_id' => $this->ws->owner->id, 'due_at' => now()->subDay()->toIso8601String(), 'priority' => 'high'])->assertCreated();
    api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Sipho’s', 'owner_id' => $sipho->id])->assertCreated();
    $k = collect(api('GET', "insights/my-work?company_id={$this->ekasi}")->json('data.kpis'))->pluck('value', 'key');
    expect($k['open'])->toBe(1)->and($k['late'])->toBe(1);

    actAs($this->ws, $sipho);
    expect(collect(api('GET', "insights/my-work?company_id={$this->ekasi}")->json('data.kpis'))->firstWhere('key', 'open')['value'])->toBe(1);
});

it('keeps the fleet to dispatchers and deals to sales people', function (): void {
    $guest = $this->ws->addMember('guest', 'Ekasi iT Solutions');
    actAs($this->ws, $guest);
    api('GET', "insights/fleet?company_id={$this->ekasi}")->assertForbidden();
    api('GET', "insights/sales?company_id={$this->ekasi}")->assertForbidden();
});
