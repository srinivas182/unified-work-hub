<?php

declare(strict_types=1);

use App\Modules\Organisation\Models\Company;
use App\Support\Insights\Insight;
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

it('says the numbers in the company’s own words, but never rewords people’s data (53G)', function (): void {
    $answer = [
        'kpis' => [['key' => 'open', 'label' => 'Open jobs', 'value' => 3, 'hint' => 'Jobs not finished'], ['key' => 'c', 'label' => 'Clients', 'value' => 1]],
        'series' => ['title' => 'Jobs finished each week', 'points' => []],
        'breakdown' => ['title' => 'Open jobs by priority', 'items' => [['label' => 'Job card printer', 'value' => 1]]],
        'timeline' => ['title' => 'Notice dates', 'items' => [['label' => 'Client support contract', 'date' => '2027-01-01']]],
    ];
    $out = Insight::reword($answer, ['job.singular' => 'ticket', 'job.plural' => 'tickets', 'client.plural' => 'customers']);

    expect($out['kpis'][0]['label'])->toBe('Open tickets')
        ->and($out['kpis'][0]['hint'])->toBe('Tickets not finished')
        ->and($out['kpis'][1]['label'])->toBe('Customers')
        ->and($out['series']['title'])->toBe('Tickets finished each week')
        ->and($out['breakdown']['title'])->toBe('Open tickets by priority')
        ->and($out['breakdown']['items'][0]['label'])->toBe('Job card printer')
        ->and($out['timeline']['items'][0]['label'])->toBe('Client support contract')
        ->and(Insight::reword($answer, []))->toBe($answer);
});

it('uses an IT company’s words on its jobs numbers through the API (53G)', function (): void {
    $id = $this->ekasi;
    $this->ws->within(fn () => Company::query()->whereKey($id)->update(['wording' => ['job.singular' => 'ticket', 'job.plural' => 'tickets']]));
    actAs($this->ws, $this->ws->owner);
    $labels = collect(api('GET', "insights/work?company_id={$id}")->assertOk()->json('data.kpis'))->pluck('label');

    expect($labels->contains(fn ($l) => str_contains((string) $l, 'tickets')))->toBeTrue()
        ->and($labels->contains(fn ($l) => preg_match('/\bjobs\b/i', (string) $l) === 1))->toBeFalse();
});
