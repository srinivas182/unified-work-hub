<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * Sprint 27A (ADR-0067): "Bill this matter" in one step: by the hour, a fixed
 * fee once, or a monthly retainer; a fee covers the hours worked.
 */
beforeEach(function (): void {
    Notification::fake();
    Carbon::setTestNow(Carbon::parse('2027-01-13 10:00', 'Africa/Johannesburg'));
    $this->ws = Workspace::create('Mokoena Attorneys', ['Mokoena Inc']);
    $this->origin = 'http://'.$this->ws->host();
    $this->firm = $this->ws->companyId('Mokoena Inc');
    $this->partner = $this->ws->addMember('company_owner', 'Mokoena Inc');
    $this->clerk = $this->ws->addMember('staff', 'Mokoena Inc');
    actAs($this->ws, $this->partner);
    $client = api('POST', 'clients', ['name' => 'Dube Family Trust', 'emails' => ['trustee@dube.example'], 'home_company_id' => $this->firm])->json('data.id');
    $this->matter = api('POST', 'jobs', ['company_id' => $this->firm, 'title' => 'Estate late T Dube', 'client_id' => $client, 'owner_id' => $this->partner->id])->json('data.id');
    api('PUT', 'time/rates', ['company_id' => $this->firm, 'cost_rate_minor' => 30000, 'bill_rate_minor' => 120000])->assertOk();
});

afterEach(fn () => Carbon::setTestNow());

function clerkHours(object $t, string $date, int $minutes): void
{
    actAs($t->ws, $t->clerk);
    api('PUT', 'time/week/cell', ['company_id' => $t->firm, 'date' => $date, 'job_id' => $t->matter, 'minutes' => $minutes])->assertOk();
    actAs($t->ws, $t->partner);
}

it('bills a fixed fee once, covering the hours, and again only if that invoice is deleted', function (): void {
    api('PUT', "time/jobs/{$this->matter}/billing", ['billing' => 'fixed'])->assertUnprocessable()->assertJsonPath('errors.fee_minor.0', 'Enter the fixed fee.');
    api('PUT', "time/jobs/{$this->matter}/billing", ['billing' => 'fixed', 'fee_minor' => 1_500_000])->assertOk()
        ->assertJsonPath('data.billing', ['mode' => 'fixed', 'fee_minor' => 1_500_000, 'fixed_billed' => false, 'retainer_through' => null]);
    clerkHours($this, '2027-01-11', 180);

    $r = api('POST', "time/jobs/{$this->matter}/bill")->assertCreated()->json('data');
    expect($r)->toMatchArray(['mode' => 'fixed', 'total_minor' => 1_500_000, 'minutes' => 180]);
    $invoice = api('GET', "billing/invoices/{$r['invoice_id']}")->json('data');
    expect($invoice['lines'])->toHaveCount(1)->and($invoice['lines'][0])->toMatchArray(['quantity_milli' => 1000, 'unit_price_minor' => 1_500_000])
        ->and($invoice['lines'][0]['description'])->toStartWith('Fixed fee:');
    // The hours were covered by the fee, so there's nothing to bill by the hour.
    expect(api('GET', "time/jobs/{$this->matter}/cost")->json('data.billable.minutes'))->toBe(0);
    api('POST', "time/jobs/{$this->matter}/bill")->assertStatus(409)->assertJsonPath('detail', 'The fixed fee for this job is already on an invoice.');

    api('DELETE', "billing/invoices/{$r['invoice_id']}")->assertNoContent();
    api('POST', "time/jobs/{$this->matter}/bill")->assertCreated();
});

it('bills a monthly retainer once a month', function (): void {
    api('PUT', "time/jobs/{$this->matter}/billing", ['billing' => 'retainer', 'fee_minor' => 500_000])->assertOk();
    $r = api('POST', "time/jobs/{$this->matter}/bill")->assertCreated()->json('data');
    expect(api('GET', "billing/invoices/{$r['invoice_id']}")->json('data.lines.0.description'))->toStartWith('Retainer for January 2027');
    api('POST', "time/jobs/{$this->matter}/bill")->assertStatus(409)->assertJsonPath('detail', 'The retainer for January 2027 is already on an invoice.');

    Carbon::setTestNow(Carbon::parse('2027-02-02 09:00', 'Africa/Johannesburg'));
    expect(api('POST', "time/jobs/{$this->matter}/bill")->assertCreated()->json('data.mode'))->toBe('retainer');
    expect(api('GET', "time/jobs/{$this->matter}/cost")->json('data.billing.retainer_through'))->toBe('2027-02');
});

it('bills by the hour by default, and only people who manage costs change billing', function (): void {
    clerkHours($this, '2027-01-12', 90);
    expect(api('POST', "time/jobs/{$this->matter}/bill")->assertCreated()->json('data'))->toMatchArray(['mode' => 'hourly', 'minutes' => 90, 'total_minor' => 180_000]);
    actAs($this->ws, $this->clerk);
    api('PUT', "time/jobs/{$this->matter}/billing", ['billing' => 'fixed', 'fee_minor' => 1])->assertForbidden();
    api('POST', "time/jobs/{$this->matter}/bill")->assertForbidden();
});
