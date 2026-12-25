<?php

declare(strict_types=1);

use App\Modules\Accounting\Services\PayrollJournals\PayrollJournals;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * Sprint 38D (ADR-0108): payroll run in SimplePay or elsewhere, into the books.
 * SimplePay's API is simulated with its documented response shapes.
 */
beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    $this->travelTo('2027-02-02 09:00:00');
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    actAs($this->ws, $this->ws->owner);
    api('POST', 'accounting/books', ['company_id' => $this->ekasi, 'industry' => 'services', 'year_end_month' => 2, 'starts_on' => '2026-03-01'])->assertCreated();
    $this->key = 'sp_'.str_repeat('k', 24);
    $this->accountingLines = ['posted_to_accounting_system' => false, 'accounting_splits' => [], 'debit' => [
        ['category' => 'income', 'line_item' => 'basic_salary', 'label' => 'Basic Salary', 'amount' => ['' => 50000.0]],
        ['category' => 'employer_contribution', 'line_item' => 'uif_employer', 'label' => 'UIF - Employer', 'amount' => ['' => 354.24]],
    ], 'credit' => [
        ['category' => 'deduction', 'line_item' => 'paye', 'label' => 'Tax (PAYE)', 'amount' => ['' => 6762.0]],
        ['category' => 'deduction', 'line_item' => 'uif_employee', 'label' => 'UIF - Employee', 'amount' => ['' => 354.24]],
        ['category' => 'employer_contribution', 'line_item' => 'uif_employer', 'label' => 'UIF - Employer', 'amount' => ['' => 354.24]],
        ['category' => 'deduction', 'line_item' => 'pension', 'label' => 'Pension Fund', 'amount' => ['' => 1500.0]],
        ['category' => 'nett', 'line_item' => 'nett_pay', 'label' => 'Nett Pay', 'amount' => ['' => 41383.76]],
    ]];
    Http::fake(function ($request) {
        if (($request->header('Authorization')[0] ?? '') !== $this->key) {
            return Http::response(['error' => 'unauthorised'], 401);
        }

        return match (true) {
            str_ends_with($request->url(), '/clients/') => Http::response([['client' => ['id' => 4411, 'name' => 'Ekasi iT (Pty) Ltd']]]),
            str_ends_with($request->url(), '/clients/4411/payment_runs') => Http::response([
                ['payment_run' => ['id' => 87908, 'wave_id' => 12, 'period_end_date' => '2027-01-31', 'total' => 41383.76, 'special' => false]],
                ['payment_run' => ['id' => 87100, 'wave_id' => 12, 'period_end_date' => '2026-12-31', 'total' => 40000.0, 'special' => false]],
            ]),
            str_ends_with($request->url(), '/payment_runs/87908/accounting') => Http::response($this->accountingLines),
            default => Http::response([], 404),
        };
    });
    api('PUT', 'integrations/simplepay', ['company_id' => null, 'values' => ['api_key' => $this->key]])->assertOk()->assertJsonPath('data.status', 'connected');
});

it('connects SimplePay on the Integrations page and checks the key', function (): void {
    $entry = api('GET', 'integrations')->json('data.entries.simplepay') ?? collect(api('GET', 'integrations')->json('data.entries'))->firstWhere('key', 'simplepay');
    expect($entry['connect'])->toBe('keys');
    $status = api('GET', 'accounting/payroll-journals?company_id='.$this->ekasi)->assertOk()->json('data');
    expect($status)->toMatchArray(['simplepay' => true, 'source' => null])->and($status['clients'])->toBe([['id' => '4411', 'name' => 'Ekasi iT (Pty) Ltd']]);
});

it('brings a SimplePay pay run into the books once, with first guesses for each line, and remembers changes', function (): void {
    api('PUT', 'accounting/payroll-journals/source', ['company_id' => $this->ekasi, 'client_id' => '4411'])->assertOk()
        ->assertJsonPath('data.source.name', 'Ekasi iT (Pty) Ltd')->assertJsonPath('data.runs.0.label', '31 Jan 2027');
    $p = api('GET', 'accounting/payroll-journals/runs/87908?company_id='.$this->ekasi)->assertOk()->json('data');
    $where = collect($p['lines'])->mapWithKeys(fn ($l) => [$l['side'].' '.$l['label'] => substr($l['account'], 0, 4)])->all();
    expect($p)->toMatchArray(['date' => '2027-01-31', 'balanced' => true, 'debits_minor' => 5035424])
        ->and($where)->toBe(['debit Basic Salary' => '6600', 'debit UIF - Employer' => '6600', 'credit Tax (PAYE)' => '2300', 'credit UIF - Employee' => '2300',
            'credit UIF - Employer' => '2300', 'credit Pension Fund' => '2360', 'credit Nett Pay' => '2350']);
    // Put the employer's UIF on its own expense account.
    $uifCost = api('POST', 'accounting/accounts', ['company_id' => $this->ekasi, 'code' => '6610', 'name' => 'UIF and SDL (company)', 'type' => 'expense', 'subtype' => 'expense'])->json('data.id');
    $done = api('POST', 'accounting/payroll-journals/runs/87908', ['company_id' => $this->ekasi, 'mappings' => ['debit: UIF - Employer' => $uifCost]]);
    $done->assertCreated();
    api('POST', 'accounting/payroll-journals/runs/87908', ['company_id' => $this->ekasi])->assertCreated()->assertJsonPath('data.entry_id', $done->json('data.entry_id'));
    $entry = api('GET', 'accounting/journals/'.$done->json('data.entry_id'))->json('data');
    expect($entry)->toMatchArray(['kind' => 'payroll_import', 'memo' => 'SimplePay pay run, 31 Jan 2027'])
        ->and(collect($entry['lines'])->where('description', 'UIF - Employer')->pluck('account')->sort()->values()->all())->toBe(['2300 PAYE, UIF and SDL owed', '6610 UIF and SDL (company)']);
    expect(api('GET', 'accounting/payroll-journals?company_id='.$this->ekasi)->json('data.runs.0.entry_id'))->toBe($done->json('data.entry_id'));
    // Remembered next time.
    $again = api('GET', 'accounting/payroll-journals/runs/87908?company_id='.$this->ekasi)->json('data.lines');
    expect(collect($again)->firstWhere('key', 'debit: UIF - Employer'))->toMatchArray(['account' => '6610 UIF and SDL (company)', 'remembered' => true])
        ->and(collect($again)->firstWhere('key', 'credit: UIF - Employer')['account'])->toBe('2300 PAYE, UIF and SDL owed');
});

it('can be reversed and brought in again', function (): void {
    api('PUT', 'accounting/payroll-journals/source', ['company_id' => $this->ekasi, 'client_id' => '4411'])->assertOk();
    $first = api('POST', 'accounting/payroll-journals/runs/87908', ['company_id' => $this->ekasi])->json('data.entry_id');
    api('POST', "accounting/journals/{$first}/reverse", ['reason' => 'pension landed wrong'])->assertCreated();
    expect(api('GET', 'accounting/payroll-journals?company_id='.$this->ekasi)->json('data.runs.0.entry_id'))->toBeNull();
    $second = api('POST', 'accounting/payroll-journals/runs/87908', ['company_id' => $this->ekasi])->assertCreated()->json('data.entry_id');
    expect($second)->not->toBe($first);
});

it('reads a payroll journal file from Sage Payroll or any other payroll', function (): void {
    $csv = "Account,Description,Debit,Credit\r\n6600,Salaries and wages,\"50 000,00\",\r\n,PAYE,,6762.00\r\n,UIF payable,,708.48\r\n,UIF company contribution,354.24,\r\n,Net salaries,,42883.76\r\n,Total,50354.24,50354.24\r\n";
    $p = api('POST', 'accounting/payroll-journals/file/preview', ['company_id' => $this->ekasi, 'csv' => $csv, 'date' => '2027-01-25', 'memo' => 'Sage Payroll, January 2027'])->assertOk()->json('data');
    expect($p['balanced'])->toBeTrue()->and($p['lines'])->toHaveCount(5)
        ->and(collect($p['lines'])->pluck('account', 'label')->map(fn ($a) => substr((string) $a, 0, 4))->all())
        ->toBe(['Salaries and wages' => '6600', 'PAYE' => '2300', 'UIF payable' => '2300', 'UIF company contribution' => '6600', 'Net salaries' => '2350']);
    $id = api('POST', 'accounting/payroll-journals/file', ['company_id' => $this->ekasi, 'csv' => $csv, 'date' => '2027-01-25', 'memo' => 'Sage Payroll, January 2027'])->assertCreated()->json('data.entry_id');
    api('POST', 'accounting/payroll-journals/file', ['company_id' => $this->ekasi, 'csv' => $csv, 'date' => '2027-01-25', 'memo' => 'Sage Payroll, January 2027'])->assertJsonPath('data.entry_id', $id);
    api('POST', 'accounting/payroll-journals/file/preview', ['company_id' => $this->ekasi, 'csv' => "Name,Notes\r\nA,B", 'date' => '2027-01-25', 'memo' => 'x'])->assertStatus(422);
    $unbalanced = "Description,Amount\r\nSalaries,100\r\nNet,-90\r\n";
    api('POST', 'accounting/payroll-journals/file', ['company_id' => $this->ekasi, 'csv' => $unbalanced, 'date' => '2027-01-25', 'memo' => 'x'])->assertStatus(422)->assertJsonPath('title', 'Debits and credits don’t match');
    expect(PayrollJournals::parse($unbalanced))->toBe([['side' => 'debit', 'category' => '', 'label' => 'Salaries', 'amount_minor' => 10000], ['side' => 'credit', 'category' => '', 'label' => 'Net', 'amount_minor' => 9000]]);
});

it('says when the key is refused, and keeps imports to the company’s own people', function (): void {
    api('PUT', 'accounting/payroll-journals/source', ['company_id' => $this->ekasi, 'client_id' => '4411'])->assertOk();
    $this->key = 'changed';
    api('GET', 'accounting/payroll-journals/runs/87908?company_id='.$this->ekasi)->assertStatus(409)->assertJsonPath('title', 'SimplePay refused the key');
    $staff = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    actAs($this->ws, $staff);
    api('POST', 'accounting/payroll-journals/runs/87908', ['company_id' => $this->ekasi])->assertForbidden();
    $o = Workspace::create('Other Group', ['Other Co']);
    expect($o->within(fn () => DB::table('acc_payroll_sources')->count()))->toBe(0);
});
