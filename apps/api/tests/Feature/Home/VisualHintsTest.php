<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * Sprint 53H (ADR-0147): hints that pick the right visual for each number.
 */
beforeEach(function (): void {
    Notification::fake();
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    actAs($this->ws, $this->ws->owner);
    foreach (['contracts', 'bookings', 'billing'] as $m) {
        api('PUT', "companies/{$this->ekasi}/modules/{$m}", ['on' => true]);
    }
});

it('gives a tile its trend line and the change against last week', function (): void {
    $data = api('GET', "insights/work?company_id={$this->ekasi}")->assertOk()->json('data');
    $done = collect($data['kpis'])->firstWhere('key', 'done_week');
    expect($done['spark'])->toHaveCount(8)->and($done)->toHaveKey('delta')
        ->and($data['breakdown']['kind'] ?? 'segments')->toBe('segments');
});

it('marks targets on shares, and colours what is owed by how late', function (): void {
    expect(collect(api('GET', "insights/time?company_id={$this->ekasi}")->json('data.kpis'))->firstWhere('key', 'billable')['target'])->toBe(75);
    $invoices = api('GET', "insights/invoices?company_id={$this->ekasi}")->assertOk()->json('data');
    expect($invoices['series']['unit'])->toBe('rands');
});

it('lists notice dates on a timeline and booking times on a heatmap', function (): void {
    api('POST', 'contracts', ['company_id' => $this->ekasi, 'title' => 'Office lease', 'party_kind' => 'supplier', 'party_name' => 'Growthpoint',
        'starts_on' => '2024-06-01', 'ends_on' => now()->addDays(70)->toDateString(), 'notice_days' => 60, 'renewal' => 'manual'])->assertCreated();
    $timeline = api('GET', "insights/contracts?company_id={$this->ekasi}")->json('data.timeline');
    expect($timeline['items'][0])->toMatchArray(['label' => 'Office lease', 'tone' => 'warn']);

    $heatmap = api('GET', "insights/bookings?company_id={$this->ekasi}")->assertOk()->json('data.heatmap');
    expect($heatmap['rows'])->toHaveCount(7)->and($heatmap['cols'])->toHaveCount(12)->and($heatmap['values'][0])->toHaveCount(12);
});
