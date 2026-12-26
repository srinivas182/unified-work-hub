<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * Sprint 53E (ADR-0146): the summary strip at the top of a record's page.
 */
beforeEach(function (): void {
    Notification::fake();
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    actAs($this->ws, $this->ws->owner);
    foreach (['billing', 'purchasing', 'property', 'assets', 'contracts', 'staff', 'leave'] as $m) {
        api('PUT', "companies/{$this->ekasi}/modules/{$m}", ['on' => true]);
    }
});

function figures(string $subject, string $id): array
{
    return collect(api('GET', "summary/{$subject}/{$id}")->assertOk()->json('data.figures'))->keyBy('key')->all();
}

it('sums up a job: checklist done, deadline and time open', function (): void {
    $job = api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Router swap', 'due_at' => now()->subDays(2)->toIso8601String()])->assertCreated()->json('data');
    $t = api('POST', "jobs/{$job['id']}/tasks", ['title' => 'Survey'])->assertCreated()->json('data');
    api('POST', "jobs/{$job['id']}/tasks", ['title' => 'Install'])->assertCreated();
    api('PATCH', "jobs/{$job['id']}/tasks/{$t['id']}", ['done' => true]);
    $f = figures('job', $job['id']);
    expect($f['due']['label'])->toBe('Late by')->and($f['due']['tone'])->toBe('bad')
        ->and($f['checklist']['hint'])->toMatch('/of 2/')->and($f)->toHaveKey('age');
});

it('sums up a client with jobs and money from other modules', function (): void {
    $client = api('POST', 'clients', ['name' => 'Orlando Clinic', 'emails' => ['admin@clinic.example'], 'home_company_id' => $this->ekasi])->assertCreated()->json('data');
    api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Network', 'client_id' => $client['id']])->assertCreated();
    $f = figures('client', $client['id']);
    expect($f['open_jobs']['value'])->toBe(1)->and($f)->toHaveKeys(['last_contact', 'companies', 'owed', 'invoiced_year', 'quotes']);
});

it('sums up quotes, invoices, suppliers, units, assets, contracts and staff', function (): void {
    $quote = api('POST', 'billing/quotes', ['company_id' => $this->ekasi])->assertCreated()->json('data');
    $invoice = api('POST', 'billing/invoices', ['company_id' => $this->ekasi])->assertCreated()->json('data');
    $supplier = api('POST', 'purchasing/suppliers', ['name' => 'Rectron', 'email' => 'accounts@rectron.example', 'company_ids' => [$this->ekasi]])->assertCreated()->json('data');
    $unit = api('POST', 'property/units', ['company_id' => $this->ekasi, 'label' => 'Unit 4', 'owner_name' => 'Mr Pillay', 'approval_limit_minor' => 250_000])->assertCreated()->json('data');
    $asset = api('POST', 'assets', ['company_id' => $this->ekasi, 'name' => 'Generator', 'kind' => 'equipment', 'cost_minor' => 1_500_000])->assertCreated()->json('data');
    $contract = api('POST', 'contracts', ['company_id' => $this->ekasi, 'title' => 'Lease', 'party_kind' => 'supplier', 'party_name' => 'Growthpoint',
        'starts_on' => '2024-06-01', 'ends_on' => now()->addDays(100)->toDateString(), 'notice_days' => 60, 'renewal' => 'manual', 'value_minor' => 3_600_000, 'value_period' => 'month'])->assertCreated()->json('data');
    $staff = api('POST', 'staff', ['company_id' => $this->ekasi, 'full_name' => 'Lerato Mokoena', 'job_title' => 'Technician', 'start_date' => now()->subYears(2)->toDateString()])->assertCreated()->json('data.record');

    expect(figures('quote', $quote['id']))->toHaveKeys(['total', 'valid', 'waiting'])
        ->and(figures('invoice', $invoice['id'])['owed']['hint'])->toBe('Not issued yet')
        ->and(figures('supplier', $supplier['id']))->toHaveKeys(['spent_year', 'open', 'to_arrive', 'to_check'])
        ->and(figures('unit', $unit['id'])['rent']['hint'])->toBe('Not let')
        ->and(figures('asset', $asset['id'])['cost']['value'])->toBe(1_500_000)
        ->and(figures('contract', $contract['id'])['yearly']['value'])->toBe(43_200_000)
        ->and(figures('contract', $contract['id'])['decide']['value'])->toBe(40);
    $s = figures('staff', $staff['id']);
    expect($s['service']['value'])->toEqual(2.0)->and($s)->toHaveKeys(['leave_days', 'leave_pending', 'leave_next']);
});

it('answers not found for records the person can’t see, other workspaces and unknown kinds', function (): void {
    $job = api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Private'])->assertCreated()->json('data');
    $guest = $this->ws->addMember('guest', 'Ekasi iT Solutions');
    actAs($this->ws, $guest);
    api('GET', "summary/job/{$job['id']}")->assertNotFound();

    actAs($this->ws, $this->ws->owner);
    api('GET', "summary/spaceship/{$job['id']}")->assertNotFound();

    $other = Workspace::create('Other Group');
    $this->ws = $other;
    $this->origin = 'http://'.$other->host();
    actAs($other, $other->owner);
    api('GET', "summary/job/{$job['id']}")->assertNotFound();
});
