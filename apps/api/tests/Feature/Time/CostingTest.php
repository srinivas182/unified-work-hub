<?php

declare(strict_types=1);

use App\Modules\Purchasing\Events\SupplierInvoiceConfirmed;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\SupplierInvoice;
use App\Modules\Time\Notifications\BudgetNews;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * Sprint 24C (ADR-0056): live cost against budget from timesheets and
 * purchases, warnings, and billable hours to a draft invoice.
 */
beforeEach(function (): void {
    Notification::fake();
    Carbon::setTestNow(Carbon::parse('2027-01-13 10:00', 'Africa/Johannesburg'));
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->boss = $this->ws->addMember('company_owner', 'Ekasi iT Solutions');
    $this->lead = $this->ws->addMember('supervisor', 'Ekasi iT Solutions');
    $this->tech = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->dev = $this->ws->addMember('staff', 'Julocode');
    actAs($this->ws, $this->boss);
    $client = api('POST', 'clients', ['name' => 'Soweto Primary', 'emails' => ['office@sowetoprimary.co.za'], 'home_company_id' => $this->ekasi])->json('data.id');
    $this->project = api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Campus Wi-Fi', 'client_id' => $client, 'owner_id' => $this->lead->id])->json('data.id');
    $this->cabling = api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Run cabling', 'client_id' => $client])->json('data.id');
    api('PUT', "jobs/{$this->cabling}/project", ['project_id' => $this->project])->assertOk();
    api('PUT', 'time/rates', ['company_id' => $this->ekasi, 'cost_rate_minor' => 25000, 'bill_rate_minor' => 45000])->assertOk();
    api('PUT', 'time/rates', ['company_id' => $this->ekasi, 'user_id' => $this->tech->id, 'cost_rate_minor' => 20000])->assertOk();
});

afterEach(fn () => Carbon::setTestNow());

function logHours(object $t, string $date, int $minutes, ?string $job = null): void
{
    actAs($t->ws, $t->tech);
    api('PUT', 'time/week/cell', ['company_id' => $t->ekasi, 'date' => $date, 'job_id' => $job ?? $t->cabling, 'minutes' => $minutes])->assertOk();
}

it('keeps rates to people who manage them, and keeps the rate each hour was logged at', function (): void {
    $rates = api('GET', "time/rates?company_id={$this->ekasi}")->assertOk()->json('data');
    expect($rates['default'])->toBe(['cost_rate_minor' => 25000, 'bill_rate_minor' => 45000])
        ->and(collect($rates['people'])->firstWhere('user.id', $this->tech->id))->toMatchArray(['cost_rate_minor' => 20000, 'bill_rate_minor' => null]);

    logHours($this, '2027-01-11', 240);
    api('GET', "time/rates?company_id={$this->ekasi}")->assertForbidden();
    api('GET', "time/jobs/{$this->project}/cost")->assertForbidden();

    actAs($this->ws, $this->boss);
    api('PUT', 'time/rates', ['company_id' => $this->ekasi, 'user_id' => $this->tech->id, 'cost_rate_minor' => 30000])->assertOk();
    $cost = api('GET', "time/jobs/{$this->project}/cost")->assertOk()->json('data');
    // 4 hours at the R200 rate they were logged at, not today's R300; billed at the default R450.
    expect($cost['labour'])->toMatchArray(['minutes' => 240, 'minor' => 80000])
        ->and($cost['billable'])->toMatchArray(['minutes' => 240, 'minor' => 180000])
        ->and($cost['jobs'])->toBe(2)->and($cost['state'])->toBe('none');
});

it('adds purchases to labour, warns near the budget and again when over', function (): void {
    actAs($this->ws, $this->lead);
    api('PUT', "time/jobs/{$this->project}/budget", ['budget_minor' => 200000, 'budget_minutes' => 1200, 'alert_percent' => 80])->assertOk();
    logHours($this, '2027-01-11', 240); // R800 labour

    $order = $this->ws->within(fn () => PurchaseOrder::query()->create(['company_id' => $this->ekasi, 'number' => 'PO-0001', 'status' => PurchaseOrder::SENT, 'job_id' => $this->cabling,
        'title' => 'Cable', 'currency' => 'ZAR', 'subtotal_minor' => 100000, 'vat_minor' => 15000, 'total_minor' => 115000, 'created_by' => $this->boss->id, 'updated_by' => $this->boss->id, 'lock_version' => 1]));
    $invoice = $this->ws->within(fn () => SupplierInvoice::query()->create(['company_id' => $this->ekasi, 'reference' => 'SI-TEST01', 'status' => SupplierInvoice::CONFIRMED, 'source' => 'upload',
        'order_id' => $order->id, 'subtotal_minor' => 60000, 'vat_minor' => 9000, 'total_minor' => 69000, 'vat_charged' => true, 'file_path' => 'x', 'file_name' => 'x.pdf',
        'file_mime' => 'application/pdf', 'file_size' => 10, 'lock_version' => 1]));
    SupplierInvoiceConfirmed::dispatch($this->ws->group->id, $this->ekasi, $invoice->id, null, $order->id, '2027-01-12', 60000, 9000, 69000);

    actAs($this->ws, $this->lead);
    $cost = api('GET', "time/jobs/{$this->project}/cost")->assertOk()->json('data');
    // R800 labour + R600 spent = R1 400; R400 still on order → R1 800 of R2 000 = 90%.
    expect($cost['purchases'])->toBe(['spent_minor' => 60000, 'committed_minor' => 40000])
        ->and($cost)->toMatchArray(['total_minor' => 140000, 'forecast_minor' => 180000, 'used_percent' => 90, 'hours_percent' => 20, 'state' => 'amber']);
    Notification::assertSentTo($this->lead, BudgetNews::class, fn (BudgetNews $n) => ! $n->over && $n->percent === 90);

    logHours($this, '2027-01-12', 120); // +R400 → 110%
    actAs($this->ws, $this->lead);
    expect(api('GET', "time/jobs/{$this->project}/cost")->json('data.state'))->toBe('red');
    Notification::assertSentTo($this->lead, BudgetNews::class, fn (BudgetNews $n) => $n->over);
    Notification::assertSentToTimes($this->lead, BudgetNews::class, 2);

    // The timesheet row warns the person logging, without money.
    actAs($this->ws, $this->tech);
    expect(api('GET', "time/week?company_id={$this->ekasi}")->json('data.rows.0.budget'))->toBe(['state' => 'red', 'used_percent' => 110]);
    expect(api('POST', 'time/cost-states', ['job_ids' => [$this->project]])->json("data.{$this->project}.state"))->toBe('red');
});

it('puts billable hours on a draft invoice once, frees them if the draft is deleted, and asks for missing rates', function (): void {
    logHours($this, '2027-01-11', 240);
    logHours($this, '2027-01-12', 90);
    actAs($this->ws, $this->boss);
    $r = api('POST', "time/jobs/{$this->project}/invoice")->assertCreated()->json('data');
    expect($r)->toMatchArray(['minutes' => 330, 'total_minor' => 247500]);
    $invoice = api('GET', "billing/invoices/{$r['invoice_id']}")->assertOk()->json('data');
    expect($invoice['status'])->toBe('draft')->and($invoice['lines'][0]['description'])->toContain('Run cabling')->toContain('5h 30m')
        ->and($invoice['lines'][0]['quantity_milli'])->toBe(5500)->and($invoice['lines'][0]['unit_price_minor'])->toBe(45000);
    api('POST', "time/jobs/{$this->project}/invoice")->assertUnprocessable();

    actAs($this->ws, $this->tech);
    api('PUT', 'time/week/cell', ['company_id' => $this->ekasi, 'date' => '2027-01-11', 'job_id' => $this->cabling, 'minutes' => 60])->assertStatus(409);

    actAs($this->ws, $this->boss);
    api('DELETE', "billing/invoices/{$r['invoice_id']}")->assertNoContent();
    expect(api('GET', "time/jobs/{$this->project}/cost")->json('data.billable.minutes'))->toBe(330);

    api('PUT', 'time/rates', ['company_id' => $this->ekasi, 'cost_rate_minor' => 25000, 'bill_rate_minor' => null])->assertOk();
    logHours($this, '2027-01-13', 60);
    actAs($this->ws, $this->boss);
    expect(api('POST', "time/jobs/{$this->project}/invoice")->assertUnprocessable()->json('detail'))->toContain('Set a bill rate for');
});

it('keeps costs to their company and workspace', function (): void {
    actAs($this->ws, $this->dev);
    api('GET', "time/jobs/{$this->project}/cost")->assertNotFound();
    api('PUT', "time/jobs/{$this->project}/budget", ['budget_minor' => 1])->assertNotFound();
    api('GET', "time/rates?company_id={$this->ekasi}")->assertForbidden();
    expect(api('POST', 'time/cost-states', ['job_ids' => [$this->project]])->json('data'))->toBe([]);

    $other = Workspace::create('Other Group', ['Other Co']);
    actAs($other, $other->addMember('company_owner', 'Other Co'));
    $this->withHeader('Origin', 'http://'.$other->host())->getJson('http://'.$other->host()."/api/v1/time/jobs/{$this->project}/cost")->assertNotFound();
});
