<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/* Sprint 39A (ADR-0109): the finance dashboard, read from the books. */
beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    $this->travelTo('2026-09-01 10:00:00');
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    actAs($this->ws, $this->ws->owner);
    api('PUT', 'billing/settings', ['company_id' => $this->ekasi, 'vat_registered' => true, 'vat_number' => '4123456789', 'invoice_prefix' => 'EKA-INV',
        'credit_prefix' => 'EKA-CN', 'invoice_due_days' => 30])->assertOk();
    $this->client = api('POST', 'clients', ['name' => 'Orlando Clinic', 'home_company_id' => $this->ekasi])->assertCreated()->json('data');
    api('POST', 'accounting/books', ['company_id' => $this->ekasi, 'industry' => 'services', 'year_end_month' => 2, 'starts_on' => '2026-03-01'])->assertCreated();
    $this->acc = fn (string $code): string => (string) $this->ws->within(fn () => DB::table('acc_accounts')->where('company_id', $this->ekasi)->where('code', $code)->value('id'));
    $this->j = fn (string $date, string $dr, string $cr, int $amount) => api('POST', 'accounting/journals', ['company_id' => $this->ekasi, 'date' => $date, 'memo' => 'Entry',
        'lines' => [['account_id' => ($this->acc)($dr), 'debit_minor' => $amount], ['account_id' => ($this->acc)($cr), 'credit_minor' => $amount]]])->assertCreated();
    $this->issue = function (int $rand, string $on): void {
        $this->travelTo($on.' 09:00:00');
        $i = api('POST', 'billing/invoices', ['company_id' => $this->ekasi, 'client_id' => $this->client['id']])->assertCreated()->json('data');
        api('PUT', "billing/invoices/{$i['id']}", ['bill_to' => ['name' => 'Orlando Clinic', 'address' => '1 Main Road'],
            'lines' => [['kind' => 'item', 'description' => 'Work', 'quantity_milli' => 1000, 'unit_price_minor' => $rand * 100]]])->assertOk();
        api('POST', "billing/invoices/{$i['id']}/issue")->assertOk();
    };
});

it('shows cash, what is owed both ways, what SARS is due, and twelve months from the books', function (): void {
    ($this->j)('2026-03-02', '1000', '3000', 10000000);   // R100 000 owner's capital into the bank
    ($this->j)('2026-07-10', '6600', '2350', 2500000);    // July salaries R25 000 (owed)
    ($this->j)('2026-07-10', '6600', '2300', 17712);      // company UIF
    ($this->j)('2026-07-10', '2350', '2300', 355812);     // PAYE and employee UIF held back
    ($this->j)('2026-08-05', '6500', '1000', 1500000);    // rent R15 000
    ($this->issue)(1000, '2026-06-15');                    // R1 150 incl. VAT, due 15 Jul: overdue by September
    ($this->issue)(2000, '2026-11-02');
    $this->travelTo('2026-11-20 09:00:00');
    $d = api('GET', 'accounting/dashboard?company_id='.$this->ekasi)->assertOk()->json('data');
    expect($d['as_at'])->toBe('2026-11-20')
        ->and($d['cash'])->toMatchArray(['total_minor' => 8500000])
        ->and($d['owed_to_you'])->toMatchArray(['total_minor' => 115000 + 230000, 'overdue_minor' => 115000, 'over_60_minor' => 115000])
        ->and($d['owed_to_you']['top'][0])->toMatchArray(['name' => 'Orlando Clinic', 'total_minor' => 345000])
        ->and($d['sars'])->toBe(['payroll_minor' => 373524, 'payroll_due' => '2026-12-07', 'vat_minor' => 15000 + 30000])
        ->and($d['staff'])->toBe(['salaries_owed_minor' => 2500000 - 355812, 'deductions_owed_minor' => 0])
        ->and($d['months'])->toHaveCount(12)
        ->and($d['year']['from'])->toBe('2026-03-01');
    $m = collect($d['months'])->keyBy('month');
    expect($m['2026-07'])->toMatchArray(['label' => 'Jul', 'costs_minor' => 2517712, 'payroll_minor' => 2517712, 'income_minor' => 0])
        ->and($m['2026-08']['costs_minor'])->toBe(1500000)
        ->and($m['2026-06'])->toMatchArray(['income_minor' => 100000, 'profit_minor' => 100000])
        ->and($m['2026-11']['income_minor'])->toBe(200000)
        ->and($d['year']['profit_minor'])->toBe(100000 + 200000 - 2517712 - 1500000)
        ->and($d['cash']['months_covered'])->toEqual(round(8500000 / intdiv(1500000, 3), 1));
});

it('keeps the dashboard to people who see the books', function (): void {
    $staff = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    actAs($this->ws, $staff);
    api('GET', 'accounting/dashboard?company_id='.$this->ekasi)->assertForbidden();
    $o = Workspace::create('Other Group', ['Other Co']);
    actAs($o, $o->owner);
    $this->withHeader('Origin', 'http://'.$o->host())->getJson($o->url('accounting/dashboard?company_id='.$this->ekasi))->assertForbidden();
});
