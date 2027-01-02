<?php

declare(strict_types=1);

use App\Modules\Payroll\Events\PayRunFinalised;
use App\Modules\Payroll\Models\PayRun;
use App\Modules\Payroll\Notifications\PayslipReady;
use App\Modules\Payroll\Services\PayRuns;
use App\Support\Http\ProblemException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * Sprint 37C (ADR-0104): pay runs, payslips on the web and phone, and the
 * books. Amounts use the hand-worked R25 000 case from Sprint 37B:
 * PAYE R3 381.00, UIF R177.12 each side, net R21 441.88.
 */
beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    $this->travelTo('2027-01-20 09:00:00');
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->thabo = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    actAs($this->ws, $this->ws->owner);
    $this->items = collect(api('GET', 'payroll/items?company_id='.$this->ekasi)->json('data'))->keyBy('key');
    $this->person = function (string $name, array $pay, ?string $userId = null): string {
        $staff = api('POST', 'staff', ['company_id' => $this->ekasi, 'full_name' => $name, 'job_title' => 'Technician', 'start_date' => '2026-02-01'])->json('data.record.id');
        if ($userId !== null) {
            $this->ws->within(fn () => DB::table('staff_records')->where('id', $staff)->update(['user_id' => $userId]));
        }

        return api('POST', 'payroll/employees', ['company_id' => $this->ekasi, 'staff_record_id' => $staff, 'frequency' => 'monthly', 'hours_per_week' => 45, 'medical_members' => 0,
            'date_of_birth' => '1988-04-12', ...$pay])->assertCreated()->json('data.id');
    };
});

it('starts a run for everyone paid monthly, with each payslip worked out and the totals', function (): void {
    ($this->person)('Thabo Nkosi', ['basis' => 'salary', 'salary_minor' => 2500000]);
    ($this->person)('Lerato Dube', ['basis' => 'salary', 'salary_minor' => 2500000]);
    ($this->person)('Sipho Weekly', ['basis' => 'hourly', 'hourly_rate_minor' => 6000, 'frequency' => 'weekly']);
    $run = api('POST', 'payroll/runs', ['company_id' => $this->ekasi, 'frequency' => 'monthly', 'pay_date' => '2027-01-25'])->assertCreated()->json('data');
    expect($run)->toMatchArray(['label' => 'January 2027', 'period_start' => '2027-01-01', 'period_end' => '2027-01-31', 'status' => 'draft', 'number' => null,
        'gross_minor' => 5000000, 'paye_minor' => 676200, 'uif_minor' => 4 * 17712, 'net_minor' => 2 * 2144188])
        ->and($run['lines'])->toHaveCount(2)
        ->and(collect($run['issues'])->pluck('message')->unique()->values()->all())->toBe(['No bank account: pay them another way, or add it under People.', 'No tax number yet: SARS needs it on their IRP5.']);
    api('POST', 'payroll/runs', ['company_id' => $this->ekasi, 'frequency' => 'monthly', 'pay_date' => '2027-01-29'])->assertStatus(409);
    api('POST', 'payroll/runs', ['company_id' => $this->ekasi, 'frequency' => 'fortnightly', 'pay_date' => '2027-01-29'])->assertStatus(422)->assertJsonPath('detail', fn ($d) => str_contains($d, 'every two weeks'));
    $week = api('POST', 'payroll/runs', ['company_id' => $this->ekasi, 'frequency' => 'weekly', 'pay_date' => '2027-01-22'])->assertCreated()->json('data');
    expect($week)->toMatchArray(['label' => 'Week ending 22 January 2027', 'period_start' => '2027-01-16']);
});

it('works a payslip out again when hours, overtime or a bonus change, and adds people who joined', function (): void {
    ($this->person)('Thabo Nkosi', ['basis' => 'salary', 'salary_minor' => 2500000]);
    $run = api('POST', 'payroll/runs', ['company_id' => $this->ekasi, 'frequency' => 'monthly', 'pay_date' => '2027-01-25'])->json('data');
    $line = $run['lines'][0]['id'];
    // R10 000 bonus adds R2 600 PAYE (Sprint 37B's hand-worked case).
    $after = api('PUT', "payroll/payslips/{$line}", ['extras' => [['item_id' => $this->items['bonus']['id'], 'amount_minor' => 1000000]]])->assertOk()->json('data');
    expect($after)->toMatchArray(['gross_minor' => 3500000, 'paye_minor' => 338100 + 260000])
        ->and($after['lines'][0]['inputs']['extras'][0]['amount_minor'])->toBe(1000000);
    ($this->person)('Lerato Dube', ['basis' => 'salary', 'salary_minor' => 2500000]);
    $refreshed = api('POST', "payroll/runs/{$run['id']}/refresh")->assertOk()->json('data');
    expect($refreshed['lines'])->toHaveCount(2)->and($refreshed['gross_minor'])->toBe(6000000);
    api('PUT', "payroll/payslips/{$line}", ['hours' => 500])->assertStatus(422);
});

it('won’t finalise when deductions are more than pay', function (): void {
    $e = ($this->person)('Thabo Nkosi', ['basis' => 'salary', 'salary_minor' => 500000]);
    api('PUT', "payroll/employees/{$e}/items", ['items' => [['item_id' => $this->items['loan']['id'] ?? $this->items->firstWhere('kind', 'deduction')['id'], 'amount_minor' => 900000]]])->assertOk();
    $run = api('POST', 'payroll/runs', ['company_id' => $this->ekasi, 'frequency' => 'monthly', 'pay_date' => '2027-01-25'])->json('data');
    expect(collect($run['issues'])->firstWhere('blocking', true)['message'])->toBe('Deductions are more than the pay.');
    api('POST', "payroll/runs/{$run['id']}/finalise")->assertStatus(422)->assertJsonPath('title', 'Someone’s pay is below nil');
});

it('finalises: numbers the run, locks it, and posts it to the books in balance', function (): void {
    api('POST', 'accounting/books', ['company_id' => $this->ekasi, 'industry' => 'services', 'year_end_month' => 2, 'starts_on' => '2026-03-01'])->assertCreated();
    ($this->person)('Thabo Nkosi', ['basis' => 'salary', 'salary_minor' => 2500000]);
    $run = api('POST', 'payroll/runs', ['company_id' => $this->ekasi, 'frequency' => 'monthly', 'pay_date' => '2027-01-25'])->json('data');
    $done = api('POST', "payroll/runs/{$run['id']}/finalise")->assertOk()->json('data');
    expect($done)->toMatchArray(['status' => 'finalised', 'number' => 1]);
    api('PUT', "payroll/payslips/{$done['lines'][0]['id']}", ['hours' => 10])->assertStatus(409);
    api('POST', "payroll/runs/{$run['id']}/finalise")->assertStatus(409);
    api('DELETE', "payroll/runs/{$run['id']}")->assertStatus(409);

    $entries = api('GET', 'accounting/journals?company_id='.$this->ekasi.'&kind=payroll')->assertOk()->json('data');
    expect($entries)->toHaveCount(1)->and($entries[0])->toMatchArray(['memo' => 'Pay run · January 2027', 'date' => '2027-01-25', 'source_type' => 'pay_run', 'by_platform' => true]);
    $lines = collect(api('GET', 'accounting/journals/'.$entries[0]['id'])->json('data.lines'))->keyBy(fn ($l) => substr($l['account'], 0, 4));
    // Salaries carry gross + the company's UIF; SARS is owed PAYE + both UIF halves; staff are owed net.
    expect($lines['6600'])->toMatchArray(['debit_minor' => 2500000 + 17712])
        ->and($lines['2300'])->toMatchArray(['credit_minor' => 338100 + 2 * 17712])
        ->and($lines['2350'])->toMatchArray(['credit_minor' => 2144188])
        ->and($lines->has('2360'))->toBeFalse();
    api('POST', "accounting/journals/{$entries[0]['id']}/reverse", ['reason' => 'testing it'])->assertStatus(409)->assertJsonPath('detail', fn ($d) => str_contains($d, 'a pay run'));
});

it('posts pension to its own owed account, adding it to books made before payroll', function (): void {
    api('POST', 'accounting/books', ['company_id' => $this->ekasi, 'industry' => 'services', 'year_end_month' => 2, 'starts_on' => '2026-03-01'])->assertCreated();
    $this->ws->within(fn () => DB::table('acc_accounts')->where('company_id', $this->ekasi)->where('system_key', 'payroll_deductions')->delete());
    $e = ($this->person)('Thabo Nkosi', ['basis' => 'salary', 'salary_minor' => 2500000]);
    api('PUT', "payroll/employees/{$e}/items", ['items' => [['item_id' => $this->items['pension_employee']['id'], 'percent_bp' => 750]]])->assertOk();
    $run = api('POST', 'payroll/runs', ['company_id' => $this->ekasi, 'frequency' => 'monthly', 'pay_date' => '2027-01-25'])->json('data');
    api('POST', "payroll/runs/{$run['id']}/finalise")->assertOk();
    $id = api('GET', 'accounting/journals?company_id='.$this->ekasi.'&kind=payroll')->json('data.0.id');
    $lines = collect(api('GET', "accounting/journals/{$id}")->json('data.lines'));
    expect($lines->firstWhere('account', '2360 Payroll deductions owed')['credit_minor'])->toBe(187500)
        ->and($lines->sum('debit_minor'))->toBe($lines->sum('credit_minor'));
});

it('shows people their own payslips once final, as JSON and a PDF, and nobody else’s', function (): void {
    $mine = ($this->person)('Thabo Nkosi', ['basis' => 'salary', 'salary_minor' => 2500000, 'bank_account' => '62012345678', 'bank_name' => 'FNB', 'bank_branch' => '250655'], $this->thabo->id);
    ($this->person)('Lerato Dube', ['basis' => 'salary', 'salary_minor' => 2500000]);
    $run = api('POST', 'payroll/runs', ['company_id' => $this->ekasi, 'frequency' => 'monthly', 'pay_date' => '2027-01-25'])->json('data');
    $lines = collect($run['lines'])->keyBy('employee_id');
    $own = $lines[$mine]['id'];
    $theirs = $lines->firstWhere('name', 'Lerato Dube')['id'];

    actAs($this->ws, $this->thabo);
    api('GET', 'payroll/my-payslips')->assertOk()->assertJsonCount(0, 'data'); // drafts stay hidden
    api('GET', "payroll/payslips/{$own}")->assertNotFound();
    api('GET', 'payroll/runs?company_id='.$this->ekasi)->assertForbidden();

    actAs($this->ws, $this->ws->owner);
    api('POST', "payroll/runs/{$run['id']}/finalise")->assertOk();

    Notification::assertSentTo($this->thabo, PayslipReady::class, fn (PayslipReady $n): bool => $n->label === 'January 2027' && str_ends_with($n->url, '/my-payslips'));
    actAs($this->ws, $this->thabo);
    expect(api('GET', 'payroll/my-payslips')->assertOk()->json('data'))->toHaveCount(1)
        ->and(api('GET', 'payroll/my-payslips')->json('data.0'))->toMatchArray(['label' => 'January 2027', 'net_minor' => 2144188, 'company' => 'Ekasi iT Solutions']);
    api('GET', "payroll/payslips/{$own}")->assertOk()->assertJsonPath('data.payslip.paye_minor', 338100);
    $pdf = api('GET', "payroll/payslips/{$own}/pdf")->assertOk();
    expect($pdf->headers->get('Content-Type'))->toBe('application/pdf')->and(str_starts_with((string) $pdf->getContent(), '%PDF'))->toBeTrue()
        ->and($pdf->headers->get('Cache-Control'))->toContain('no-store');
    api('GET', "payroll/payslips/{$theirs}")->assertNotFound();
    api('GET', "payroll/payslips/{$theirs}/pdf")->assertNotFound();
});

it('flags take-home that moved more than a quarter since the last run', function (): void {
    $e = ($this->person)('Thabo Nkosi', ['basis' => 'salary', 'salary_minor' => 2500000]);
    $dec = api('POST', 'payroll/runs', ['company_id' => $this->ekasi, 'frequency' => 'monthly', 'pay_date' => '2026-12-24'])->json('data');
    api('POST', "payroll/runs/{$dec['id']}/finalise")->assertOk();
    $jan = api('POST', 'payroll/runs', ['company_id' => $this->ekasi, 'frequency' => 'monthly', 'pay_date' => '2027-01-25'])->json('data');
    expect($jan['lines'][0]['previous_net_minor'])->toBe($dec['lines'][0]['net_minor'])
        ->and(collect($jan['issues'])->pluck('message')->filter(fn ($m) => str_contains($m, 'quarter'))->all())->toBe([]);
    $after = api('PUT', "payroll/payslips/{$jan['lines'][0]['id']}", ['extras' => [['item_id' => $this->items['bonus']['id'], 'amount_minor' => 2500000]]])->json('data');
    expect(collect($after['issues'])->pluck('message')->all())->toContain('Take-home is up more than a quarter on last time. Check it’s meant to be.');
});

it('keeps pay runs and payslips inside their own group', function (): void {
    ($this->person)('Thabo Nkosi', ['basis' => 'salary', 'salary_minor' => 2500000]);
    $run = api('POST', 'payroll/runs', ['company_id' => $this->ekasi, 'frequency' => 'monthly', 'pay_date' => '2027-01-25'])->json('data');
    $other = Workspace::create('Other Group', ['Other Co']);
    expect($other->within(fn () => DB::table('pay_runs')->count()))->toBe(0)->and($other->within(fn () => DB::table('pay_run_lines')->count()))->toBe(0);
    actAs($other, $other->owner);
    $o = 'http://'.$other->host();
    $this->withHeader('Origin', $o)->getJson($other->url("payroll/runs/{$run['id']}"))->assertNotFound();
    $this->withHeader('Origin', $o)->getJson($other->url("payroll/payslips/{$run['lines'][0]['id']}/pdf"))->assertNotFound();
    $this->withHeader('Origin', $o)->postJson($other->url("payroll/runs/{$run['id']}/finalise"))->assertNotFound();
});

it('finalises once when two admins (or a double tap) finalise at the same moment', function (): void {
    Event::fake([PayRunFinalised::class]);
    ($this->person)('Thabo Nkosi', ['basis' => 'salary', 'salary_minor' => 2500000]);
    $run = api('POST', 'payroll/runs', ['company_id' => $this->ekasi, 'frequency' => 'monthly', 'pay_date' => '2027-01-25'])->assertCreated()->json('data');
    // The second request read the run while it was still a draft.
    $stale = $this->ws->within(fn () => PayRun::query()->findOrFail($run['id']));
    api('POST', "payroll/runs/{$run['id']}/finalise")->assertOk()->assertJsonPath('data.number', 1);
    expect(fn () => asPerson($this->ws, $this->ws->owner->id, fn () => app(PayRuns::class)->finalise($stale)))
        ->toThrow(ProblemException::class, 'This pay run is final.');
    expect(api('GET', "payroll/runs/{$run['id']}")->json('data.number'))->toBe(1);
    Event::assertDispatchedTimes(PayRunFinalised::class, 1);
});
