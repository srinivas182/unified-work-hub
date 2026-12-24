<?php

declare(strict_types=1);

use App\Modules\Audit\Models\AuditEvent;
use App\Support\Mail\DocumentEmail;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * Sprint 34C (ADR-0095): client statements, by hand and each month.
 */
beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    $this->travelTo('2026-07-01 09:00:00');
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->finance = $this->ws->addMember('finance', 'Ekasi iT Solutions');
    actAs($this->ws, $this->ws->owner);
    api('PUT', 'billing/settings', ['company_id' => $this->ekasi, 'vat_registered' => true, 'vat_number' => '4123456789', 'invoice_prefix' => 'EKA-INV',
        'credit_prefix' => 'EKA-CN', 'invoice_due_days' => 30, 'bank_details' => "FNB · Ekasi iT Solutions\nAccount 62000004417 · Branch 250655"])->assertOk();
    $this->orlando = api('POST', 'clients', ['name' => 'Orlando Clinic', 'home_company_id' => $this->ekasi])->assertCreated()->json('data');
    $this->acme = api('POST', 'clients', ['name' => 'Acme Construction', 'home_company_id' => $this->ekasi])->assertCreated()->json('data');
    actAs($this->ws, $this->finance);
});

function stmtInvoice(object $t, array $client, int $rand, string $on, ?string $email = 'accounts@orlando.co.za'): array
{
    $t->travelTo($on.' 09:00:00');
    $i = api('POST', 'billing/invoices', ['company_id' => $t->ekasi, 'client_id' => $client['id']])->assertCreated()->json('data');
    api('PUT', "billing/invoices/{$i['id']}", ['bill_to' => array_filter(['name' => $client['name'], 'address' => '1 Main Road', 'email' => $email]),
        'lines' => [['kind' => 'item', 'description' => 'Work', 'quantity_milli' => 1000, 'unit_price_minor' => $rand * 100]]])->assertOk();

    return api('POST', "billing/invoices/{$i['id']}/issue")->assertOk()->json('data');
}

it('builds a statement with the brought-forward balance, a running balance and how late what’s left is', function (): void {
    stmtInvoice($this, $this->orlando, 1000, '2026-07-01');             // R 1 150, due 31 Jul
    $b = stmtInvoice($this, $this->orlando, 2000, '2026-09-10');        // R 2 300, due 10 Oct
    $this->travelTo('2026-10-20 09:00:00');
    api('POST', "billing/invoices/{$b['id']}/payments", ['amount_minor' => 100000, 'method' => 'eft', 'received_on' => '2026-10-05'])->assertCreated();

    $s = api('GET', "billing/statements/{$this->orlando['id']}?company_id={$this->ekasi}&from=2026-08-01&to=2026-10-31")->assertOk()->json('data');
    expect($s)->toMatchArray(['client' => 'Orlando Clinic', 'email' => 'accounts@orlando.co.za', 'opening_minor' => 115000, 'closing_minor' => 245000])
        ->and(array_column($s['lines'], 'balance_minor'))->toBe([345000, 245000])
        ->and($s['ageing'])->toBe(['current' => 0, 'days_1_30' => 130000, 'days_31_60' => 0, 'days_61_90' => 0, 'days_90_plus' => 115000]); // as at 31 Oct: 21 and 92 days late

    $pdf = $this->get($this->ws->url("billing/statements/{$this->orlando['id']}/pdf?company_id={$this->ekasi}&from=2026-08-01&to=2026-10-31"), ['Origin' => $this->origin])->assertOk();
    expect($pdf->headers->get('Content-Type'))->toBe('application/pdf')->and(substr((string) $pdf->getContent(), 0, 5))->toBe('%PDF-');
    api('GET', "billing/statements/{$this->orlando['id']}?company_id={$this->ekasi}&from=2026-10-31&to=2026-08-01")->assertUnprocessable();
});

it('emails one statement, or everyone who owes, and says who has no email address', function (): void {
    stmtInvoice($this, $this->orlando, 1000, '2026-09-01');
    stmtInvoice($this, $this->acme, 3000, '2026-09-15', null);
    $this->travelTo('2026-10-31 09:00:00');

    api('POST', "billing/statements/{$this->acme['id']}/send?company_id={$this->ekasi}")->assertUnprocessable()->assertJsonPath('title', 'No email address');
    api('POST', "billing/statements/{$this->acme['id']}/send?company_id={$this->ekasi}", ['email' => 'pay@acme.co.za', 'message' => 'Please settle by Friday.'])
        ->assertOk()->assertJsonPath('data.sent_to', 'pay@acme.co.za');
    Mail::assertSent(DocumentEmail::class, fn (DocumentEmail $m): bool => $m->hasTo('pay@acme.co.za') && $m->noun === 'statement' && $m->pdf !== null
        && str_contains(implode(' ', $m->lines), 'R 3 450.00') && $m->message === 'Please settle by Friday.');

    $all = api('POST', 'billing/statements/send-all', ['company_id' => $this->ekasi, 'as_at' => '2026-10-31'])->assertOk()->json('data');
    expect($all)->toBe(['sent' => 1, 'skipped' => ['Acme Construction']]);
    Mail::assertSent(DocumentEmail::class, fn (DocumentEmail $m): bool => $m->hasTo('accounts@orlando.co.za'));
    expect($this->ws->within(fn () => AuditEvent::query()->where('action', 'billing.statement.sent')->count()))->toBe(2);
});

it('sends statements each month on the chosen day by itself', function (): void {
    stmtInvoice($this, $this->orlando, 1000, '2026-09-01');
    $this->travelTo('2026-10-20 09:00:00');
    api('PUT', 'billing/statements/schedule', ['company_id' => $this->ekasi, 'day' => 31])->assertUnprocessable();
    api('PUT', 'billing/statements/schedule', ['company_id' => $this->ekasi, 'day' => 1])->assertOk()->assertJsonPath('data.day', 1);
    expect(DB::table('billing_statement_due')->value('next_run_on'))->toBe('2026-11-01');
    api('GET', 'billing/statements/schedule?company_id='.$this->ekasi)->assertJsonPath('data.day', 1);

    $this->artisan('billing:send-statements')->assertSuccessful();
    Mail::assertNothingSent();
    $this->travelTo('2026-11-01 07:40:00');
    $this->artisan('billing:send-statements')->assertSuccessful();
    Mail::assertSent(DocumentEmail::class, fn (DocumentEmail $m): bool => $m->hasTo('accounts@orlando.co.za') && $m->number === 'as at 31 Oct 2026');
    expect(DB::table('billing_statement_due')->value('next_run_on'))->toBe('2026-12-01');

    api('PUT', 'billing/statements/schedule', ['company_id' => $this->ekasi, 'day' => null])->assertOk();
    expect(DB::table('billing_statement_due')->count())->toBe(0);
    expect(collect(app(Schedule::class)->events())->contains(fn ($e) => str_contains((string) $e->command, 'billing:send-statements')))->toBeTrue();
});

it('keeps statements to people who can see invoices', function (): void {
    stmtInvoice($this, $this->orlando, 1000, '2026-09-01');
    $staff = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    actAs($this->ws, $staff);
    api('GET', "billing/statements/{$this->orlando['id']}?company_id={$this->ekasi}")->assertForbidden();
    api('POST', 'billing/statements/send-all', ['company_id' => $this->ekasi])->assertForbidden();
    $other = Workspace::create('Other Group', ['Other Co']);
    $this->ws = $other;
    $this->origin = 'http://'.$other->host();
    actAs($other, $other->owner);
    api('GET', "billing/statements/{$this->orlando['id']}?company_id={$this->ekasi}")->assertForbidden();
    Mail::assertNothingSent();
});
