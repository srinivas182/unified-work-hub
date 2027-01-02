<?php

declare(strict_types=1);

use App\Modules\Billing\Events\InvoiceIssued;
use App\Modules\Billing\Models\RecurringInvoice;
use App\Modules\Billing\Notifications\RepeatInvoiceNews;
use App\Modules\Billing\Services\RecurringInvoices;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Roles\PermissionResolver;
use App\Support\Mail\DocumentEmail;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/* Batch C (ADR-0171): "Repeat this invoice". */

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2027-01-20 08:00', 'Africa/Johannesburg'));
    Notification::fake();
    Mail::fake();
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->admin = $this->ws->addMember('company_admin', 'Ekasi iT Solutions');
    $this->sipho = $this->ws->addMember('job_lead', 'Ekasi iT Solutions');
    $this->juloAdmin = $this->ws->addMember('company_admin', 'Julocode');
    actAs($this->ws, $this->admin);
    api('PUT', 'billing/settings', ['company_id' => $this->ekasi, 'vat_registered' => true, 'vat_number' => '4123456789', 'invoice_prefix' => 'EKA-INV', 'invoice_due_days' => 7])->assertOk();
    $this->client = api('POST', 'clients', ['name' => 'Orlando Clinic', 'home_company_id' => $this->ekasi])->json('data');
    actAs($this->ws, $this->sipho);
    $i = api('POST', 'billing/invoices', ['company_id' => $this->ekasi, 'client_id' => $this->client['id']])->json('data');
    $this->invoice = api('PUT', "billing/invoices/{$i['id']}", ['title' => 'Monthly support', 'bill_to' => ['name' => 'Orlando Clinic', 'address' => '1 Mahalefele Road', 'email' => 'accounts@orlandoclinic.co.za'],
        'lines' => [['kind' => 'item', 'description' => 'IT support retainer', 'quantity_milli' => 1000, 'unit_price_minor' => 250000]]])->json('data');
    api('POST', "billing/invoices/{$i['id']}/issue")->assertOk();
});

afterEach(fn () => Carbon::setTestNow());

function repeatRun(string $on): void
{
    Carbon::setTestNow(Carbon::parse($on.' 06:05', 'Africa/Johannesburg'));
    test()->artisan('billing:repeat-invoices')->assertSuccessful();
}

it('falls on the last day of shorter months for the 29th to 31st, and back on the 31st after', function (): void {
    $r = new RecurringInvoice(['frequency' => 'monthly', 'starts_on' => '2027-01-31', 'day_of_month' => 31]);
    $dates = array_map(fn (int $i): string => RecurringInvoices::occurrence($r, $i)->toDateString(), range(0, 4));
    expect($dates)->toBe(['2027-01-31', '2027-02-28', '2027-03-31', '2027-04-30', '2027-05-31']);

    $leap = new RecurringInvoice(['frequency' => 'yearly', 'starts_on' => '2027-02-28', 'day_of_month' => 29]);
    expect(RecurringInvoices::occurrence($leap, 0)->toDateString())->toBe('2027-02-28')
        ->and(RecurringInvoices::occurrence($leap, 1)->toDateString())->toBe('2028-02-29');

    // The chosen day is before the start: the first one is next month.
    $later = new RecurringInvoice(['frequency' => 'quarterly', 'starts_on' => '2027-01-20', 'day_of_month' => 1]);
    expect(RecurringInvoices::occurrence($later, 0)->toDateString())->toBe('2027-02-01')
        ->and(RecurringInvoices::occurrence($later, 1)->toDateString())->toBe('2027-05-01');

    $weekly = new RecurringInvoice(['frequency' => 'weekly', 'starts_on' => '2027-01-22']);
    expect(RecurringInvoices::occurrence($weekly, 2)->toDateString())->toBe('2027-02-05');
});

it('makes, numbers and emails each month’s invoice once, even when the scheduler runs twice', function (): void {
    Event::fake([InvoiceIssued::class]);
    $repeat = api('POST', "billing/invoices/{$this->invoice['id']}/repeat", ['frequency' => 'monthly', 'starts_on' => '2027-01-31', 'mode' => 'issue', 'send_email' => true])
        ->assertCreated()->json('data');
    expect($repeat)->toMatchArray(['status' => 'active', 'next_on' => '2027-01-31', 'day_of_month' => 31, 'email_to' => 'accounts@orlandoclinic.co.za', 'total_minor' => 287500, 'due_days' => 7]);
    api('POST', "billing/invoices/{$this->invoice['id']}/repeat", ['frequency' => 'monthly', 'starts_on' => '2027-01-31', 'mode' => 'issue'])->assertStatus(409);

    repeatRun('2027-01-30');
    expect(api('GET', "billing/repeats/{$repeat['id']}")->json('data.made_count'))->toBe(0);

    repeatRun('2027-01-31');
    repeatRun('2027-01-31'); // a second run the same day changes nothing
    $after = api('GET', "billing/repeats/{$repeat['id']}")->json('data');
    expect($after)->toMatchArray(['made_count' => 1, 'next_on' => '2027-02-28'])
        ->and($after['recent'][0])->toMatchArray(['period_on' => '2027-01-31', 'outcome' => 'issued', 'number' => 'EKA-INV0002']);
    $made = api('GET', "billing/invoices/{$after['recent'][0]['invoice_id']}")->json('data');
    expect($made)->toMatchArray(['status' => 'issued', 'issued_on' => '2027-01-31', 'due_on' => '2027-02-07', 'recurring_id' => $repeat['id'], 'client_id' => $this->client['id']])
        ->and($made['totals']['total_minor'])->toBe(287500);
    Event::assertDispatchedTimes(InvoiceIssued::class, 1);
    Mail::assertSent(DocumentEmail::class, 1);
    Mail::assertSent(DocumentEmail::class, fn (DocumentEmail $m): bool => $m->hasTo('accounts@orlandoclinic.co.za'));

    // Missed days (servers down) catch up: February's is made on 2 March.
    repeatRun('2027-03-02');
    expect(api('GET', "billing/repeats/{$repeat['id']}")->json('data'))->toMatchArray(['made_count' => 2, 'next_on' => '2027-03-31']);
});

it('saves a draft for someone to check, and tells the person who set it up', function (): void {
    $repeat = api('POST', "billing/invoices/{$this->invoice['id']}/repeat", ['frequency' => 'weekly', 'starts_on' => '2027-01-22', 'mode' => 'draft', 'send_email' => true])->json('data');
    expect($repeat['send_email'])->toBeFalse(); // drafts are never emailed
    repeatRun('2027-01-22');
    $run = api('GET', "billing/repeats/{$repeat['id']}")->json('data');
    expect($run['recent'][0]['outcome'])->toBe('draft')->and($run['next_on'])->toBe('2027-01-29');
    expect(api('GET', "billing/invoices/{$run['recent'][0]['invoice_id']}")->json('data'))->toMatchArray(['status' => 'draft', 'number' => null]);
    Notification::assertSentTo($this->sipho, RepeatInvoiceNews::class, fn (RepeatInvoiceNews $n): bool => $n->kind === 'draft');
    Mail::assertNothingSent();
});

it('keeps it as a draft when it can’t be finished, and says why', function (): void {
    $i = api('POST', 'billing/invoices', ['company_id' => $this->ekasi])->json('data');
    api('PUT', "billing/invoices/{$i['id']}", ['bill_to' => ['name' => 'No Address Ltd'],
        'lines' => [['kind' => 'item', 'description' => 'Big retainer', 'quantity_milli' => 1000, 'unit_price_minor' => 600000]]]);
    $repeat = api('POST', "billing/invoices/{$i['id']}/repeat", ['frequency' => 'monthly', 'starts_on' => '2027-01-25', 'mode' => 'issue'])->assertCreated()->json('data');
    repeatRun('2027-01-25');
    $recent = api('GET', "billing/repeats/{$repeat['id']}")->json('data.recent.0');
    expect($recent['outcome'])->toBe('draft')->and($recent['note'])->toContain('client’s address');
    Notification::assertSentTo($this->sipho, RepeatInvoiceNews::class, fn (RepeatInvoiceNews $n): bool => $n->kind === 'left_draft');
});

it('stops after the number of invoices asked for, or the last date', function (): void {
    $count = api('POST', "billing/invoices/{$this->invoice['id']}/repeat", ['frequency' => 'weekly', 'starts_on' => '2027-01-21', 'max_count' => 2, 'mode' => 'issue'])->json('data');
    repeatRun('2027-01-21');
    repeatRun('2027-01-28');
    repeatRun('2027-02-04');
    expect(api('GET', "billing/repeats/{$count['id']}")->json('data'))->toMatchArray(['made_count' => 2, 'status' => 'finished', 'next_on' => null]);

    Carbon::setTestNow(Carbon::parse('2027-01-20 08:00', 'Africa/Johannesburg'));
    api('POST', "billing/invoices/{$this->invoice['id']}/repeat", ['frequency' => 'monthly', 'starts_on' => '2027-01-25', 'ends_on' => '2027-01-24', 'mode' => 'issue'])->assertStatus(422);
    api('POST', "billing/invoices/{$this->invoice['id']}/repeat", ['frequency' => 'monthly', 'starts_on' => '2027-01-10', 'mode' => 'issue'])->assertStatus(422); // in the past
    $i = api('POST', 'billing/invoices', ['company_id' => $this->ekasi])->json('data');
    api('PUT', "billing/invoices/{$i['id']}", ['bill_to' => ['name' => 'Orlando Clinic'], 'lines' => [['kind' => 'item', 'description' => 'Hosting', 'quantity_milli' => 1000, 'unit_price_minor' => 10000]]]);
    $dated = api('POST', "billing/invoices/{$i['id']}/repeat", ['frequency' => 'monthly', 'starts_on' => '2027-01-25', 'ends_on' => '2027-03-01', 'mode' => 'issue'])->json('data');
    repeatRun('2027-01-25');
    repeatRun('2027-02-25');
    expect(api('GET', "billing/repeats/{$dated['id']}")->json('data'))->toMatchArray(['made_count' => 2, 'status' => 'finished']);
});

it('pauses, skips dates missed while paused, resumes and stops for good', function (): void {
    $repeat = api('POST', "billing/invoices/{$this->invoice['id']}/repeat", ['frequency' => 'monthly', 'starts_on' => '2027-01-25', 'mode' => 'issue'])->json('data');
    api('POST', "billing/repeats/{$repeat['id']}/pause")->assertOk()->assertJsonPath('data.status', 'paused');
    api('POST', "billing/repeats/{$repeat['id']}/pause")->assertStatus(409);
    repeatRun('2027-01-25');
    expect(api('GET', "billing/repeats/{$repeat['id']}")->json('data.made_count'))->toBe(0);

    Carbon::setTestNow(Carbon::parse('2027-03-10 09:00', 'Africa/Johannesburg'));
    expect(api('POST', "billing/repeats/{$repeat['id']}/resume")->assertOk()->json('data'))->toMatchArray(['status' => 'active', 'next_on' => '2027-03-25']);
    api('POST', "billing/repeats/{$repeat['id']}/stop")->assertOk()->assertJsonPath('data.status', 'stopped');
    api('POST', "billing/repeats/{$repeat['id']}/resume")->assertStatus(409);
    repeatRun('2027-03-25');
    expect(api('GET', "billing/repeats/{$repeat['id']}")->json('data.made_count'))->toBe(0);
    expect(api('GET', "billing/repeats?company_id={$this->ekasi}")->json('data.repeats.0.status'))->toBe('stopped');
});

it('pauses by itself and says why when the person who set it up can’t write invoices any more', function (): void {
    $repeat = api('POST', "billing/invoices/{$this->invoice['id']}/repeat", ['frequency' => 'monthly', 'starts_on' => '2027-01-25', 'mode' => 'issue'])->json('data');
    $this->ws->within(fn () => Membership::query()->where('user_id', $this->sipho->id)->update(['role' => 'staff']));
    app(PermissionResolver::class)->forget();
    repeatRun('2027-01-25');
    actAs($this->ws, $this->admin);
    expect(api('GET', "billing/repeats/{$repeat['id']}")->json('data'))->toMatchArray(['status' => 'paused', 'made_count' => 0])
        ->and(api('GET', "billing/repeats/{$repeat['id']}")->json('data.problem'))->toContain('can no longer write invoices');
});

it('keeps repeats to their company and group', function (): void {
    $repeat = api('POST', "billing/invoices/{$this->invoice['id']}/repeat", ['frequency' => 'monthly', 'starts_on' => '2027-01-25', 'mode' => 'issue'])->json('data');
    actAs($this->ws, $this->juloAdmin);
    api('GET', "billing/repeats/{$repeat['id']}")->assertNotFound();
    api('POST', "billing/repeats/{$repeat['id']}/pause")->assertNotFound();
    api('GET', 'billing/repeats?company_id='.$this->ekasi)->assertForbidden();
    api('POST', "billing/invoices/{$this->invoice['id']}/repeat", ['frequency' => 'monthly', 'starts_on' => '2027-01-25', 'mode' => 'issue'])->assertNotFound();

    $other = Workspace::create('Other Group');
    actAs($other, $other->owner);
    $o = 'http://'.$other->host();
    $this->withHeader('Origin', $o)->getJson($other->url("billing/repeats/{$repeat['id']}"))->assertNotFound();
    $this->withHeader('Origin', $o)->postJson($other->url("billing/repeats/{$repeat['id']}/stop"))->assertNotFound();
});
