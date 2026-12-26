<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * Sprint 53B (ADR-0146): numbers on the money and stock pages.
 */
beforeEach(function (): void {
    Notification::fake();
    $this->travelTo('2026-12-24 10:00:00');
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    actAs($this->ws, $this->ws->owner);
    foreach (['billing', 'purchasing', 'expenses', 'payroll', 'stock', 'contracts'] as $m) {
        api('PUT', "companies/{$this->ekasi}/modules/{$m}", ['on' => true]);
    }
});

it('answers for every money and stock page', function (string $page): void {
    actAs($this->ws, $this->ws->owner);
    $data = api('GET', "insights/{$page}?company_id={$this->ekasi}")->assertOk()->json('data');
    expect($data['kpis'])->not->toBeEmpty()->and($data['kpis'][0])->toHaveKeys(['key', 'label', 'value', 'format', 'tone']);
    if ($data['series'] !== null) {
        expect($data['series']['points'])->toHaveCount(8);
    }
})->with(['quotes', 'invoices', 'purchasing', 'expenses', 'payroll', 'stock', 'contracts']);

it('counts contracts ending soon, the notice to give and the value per year', function (): void {
    actAs($this->ws, $this->ws->owner);
    api('POST', 'contracts', ['company_id' => $this->ekasi, 'title' => 'Office lease', 'party_kind' => 'supplier', 'party_name' => 'Growthpoint',
        'starts_on' => '2024-06-01', 'ends_on' => '2027-02-15', 'notice_days' => 60, 'renewal' => 'manual', 'value_minor' => 3_600_000, 'value_period' => 'month'])->assertCreated();
    api('POST', 'contracts', ['company_id' => $this->ekasi, 'title' => 'Support for Orlando Clinic', 'party_kind' => 'client', 'party_name' => 'Orlando Clinic',
        'starts_on' => '2026-01-01', 'ends_on' => '2028-12-31', 'notice_days' => 30, 'renewal' => 'manual', 'value_minor' => 12_000_000, 'value_period' => 'year'])->assertCreated();
    $k = collect(api('GET', "insights/contracts?company_id={$this->ekasi}")->json('data.kpis'))->pluck('value', 'key');
    expect($k->all())->toMatchArray(['active' => 2, 'ending' => 1, 'notice' => 1, 'yearly' => 43_200_000 + 12_000_000]);
});

it('shows staff their own claims, finance everyone’s', function (): void {
    $thabo = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $sipho = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $finance = $this->ws->addMember('finance', 'Ekasi iT Solutions');
    foreach ([[$thabo, 25000], [$sipho, 40000]] as [$who, $amount]) {
        actAs($this->ws, $who);
        api('POST', 'expenses', ['company_id' => $this->ekasi, 'spent_on' => '2026-12-22', 'merchant' => 'Engen Soweto', 'category' => 'fuel',
            'amount_minor' => $amount, 'vat_minor' => 0, 'no_receipt_reason' => 'Slip faded in the bakkie'])->assertCreated();
    }
    actAs($this->ws, $thabo);
    $mine = collect(api('GET', "insights/expenses?company_id={$this->ekasi}")->assertOk()->json('data.kpis'))->pluck('value', 'key');
    expect($mine['spent_month'])->toBe(25000);

    actAs($this->ws, $finance);
    $all = api('GET', "insights/expenses?company_id={$this->ekasi}")->assertOk()->json('data');
    expect(collect($all['kpis'])->firstWhere('key', 'spent_month')['value'])->toBe(65000)
        ->and($all['breakdown']['items'][0]['value'])->toBe(650);
});

it('shows people who ask to buy their own requests, not every purchase (53G)', function (): void {
    $thabo = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $sipho = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    foreach ([$thabo, $sipho] as $who) {
        actAs($this->ws, $who);
        api('POST', 'purchasing/requests', ['company_id' => $this->ekasi, 'title' => 'Cable', 'ask' => true, 'supplier_name' => 'Builders Warehouse',
            'lines' => [['description' => 'Cat6 cable', 'quantity_milli' => 1000, 'unit_price_minor' => 50000]]])->assertCreated();
    }
    actAs($this->ws, $thabo);
    $mine = collect(api('GET', "insights/purchasing?company_id={$this->ekasi}")->assertOk()->json('data.kpis'))->pluck('value', 'key');

    expect($mine->keys()->all())->toBe(['waiting', 'approved', 'declined'])
        ->and($mine['waiting'])->toBe(1);
});

it('keeps payroll to payroll managers, and another workspace out', function (): void {
    $staff = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    actAs($this->ws, $staff);
    api('GET', "insights/payroll?company_id={$this->ekasi}")->assertForbidden();
    api('GET', "insights/invoices?company_id={$this->ekasi}")->assertForbidden();

    $other = Workspace::create('Other Group');
    $this->ws = $other;
    $this->origin = 'http://'.$other->host();
    actAs($other, $other->owner);
    api('GET', "insights/contracts?company_id={$this->ekasi}")->assertForbidden();
});
