<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * Sprint 38A (ADR-0105): the monthly EMP201 from final pay runs, recording
 * SARS's payment reference, and the bank payments file.
 */
beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    $this->travelTo('2027-01-26 09:00:00');
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    actAs($this->ws, $this->ws->owner);
    api('PUT', 'payroll/settings', ['company_id' => $this->ekasi, 'paye_reference' => '7000000006', 'uif_reference' => 'U000000006', 'sdl' => 'yes', 'sdl_reference' => 'L000000006', 'pay_day' => 25])->assertOk();
    $this->person = function (string $name, array $pay): string {
        $staff = api('POST', 'staff', ['company_id' => $this->ekasi, 'full_name' => $name, 'job_title' => 'Technician', 'start_date' => '2026-02-01'])->json('data.record.id');

        return api('POST', 'payroll/employees', ['company_id' => $this->ekasi, 'staff_record_id' => $staff, 'frequency' => 'monthly', 'hours_per_week' => 45, 'medical_members' => 0,
            'date_of_birth' => '1988-04-12', 'basis' => 'salary', ...$pay])->assertCreated()->json('data.id');
    };
    $this->run = function (string $date, string $frequency = 'monthly'): array {
        $r = api('POST', 'payroll/runs', ['company_id' => $this->ekasi, 'frequency' => $frequency, 'pay_date' => $date])->assertCreated()->json('data');

        return api('POST', "payroll/runs/{$r['id']}/finalise")->assertOk()->json('data');
    };
});

it('adds up the EMP201 from the month’s final runs, due on the 7th or the working day before', function (): void {
    ($this->person)('Thabo Nkosi', ['salary_minor' => 2500000, 'bank' => 'fnb', 'bank_account' => '62012345678', 'bank_account_type' => 'cheque']);
    ($this->person)('Lerato Dube', ['salary_minor' => 2500000]);
    ($this->run)('2027-01-25');
    $m = api('GET', 'payroll/emp201?company_id='.$this->ekasi)->assertOk()->json('data.0');
    // Two people on R25 000: PAYE 2 × R3 381, UIF 4 × R177.12, SDL 1% of R50 000.
    expect($m)->toMatchArray(['period' => '2027-01', 'label' => 'January 2027', 'due_on' => '2027-02-05', 'paye_minor' => 676200, 'uif_minor' => 70848, 'sdl_minor' => 50000,
        'eti_minor' => 0, 'total_minor' => 676200 + 70848 + 50000, 'submitted' => null])
        ->and($m['references'])->toBe(['paye' => '7000000006', 'sdl' => 'L000000006', 'uif' => 'U000000006']);
});

it('records the payment reference and shows a difference if a later run changes the month', function (): void {
    ($this->person)('Thabo Nkosi', ['salary_minor' => 2500000]);
    ($this->run)('2027-01-25');
    api('PUT', 'payroll/emp201/2027-01', ['company_id' => $this->ekasi, 'prn' => '8000000006LC2701X1'])->assertStatus(422)->assertJsonValidationErrors('prn');
    $done = api('PUT', 'payroll/emp201/2027-01', ['company_id' => $this->ekasi, 'prn' => '7000000006lc2701x01'])->assertOk()->json('data');
    expect($done['submitted'])->toMatchArray(['prn' => '7000000006LC2701X01', 'difference_minor' => 0]);
    api('PUT', 'payroll/emp201/2026-11', ['company_id' => $this->ekasi, 'prn' => '7000000006LC2611X01'])->assertStatus(422);
    // A weekly run paid in January after the EMP201 went in.
    ($this->person)('Sipho Weekly', ['basis' => 'hourly', 'hourly_rate_minor' => 6000, 'frequency' => 'weekly']);
    ($this->run)('2027-01-29', 'weekly');
    $m = api('GET', 'payroll/emp201?company_id='.$this->ekasi)->json('data.0');
    expect($m['submitted']['difference_minor'])->toBeGreaterThan(0)->and($m['runs'])->toHaveCount(2);
});

it('makes a bank file of final runs only, with full account numbers, safe cells and an audit entry', function (): void {
    ($this->person)('Thabo Nkosi', ['salary_minor' => 2500000, 'bank' => 'fnb', 'bank_account' => '62012345678', 'bank_account_type' => 'cheque']);
    ($this->person)('=cmd|Evil', ['salary_minor' => 2500000, 'bank' => 'capitec', 'bank_account' => '1234567890', 'bank_account_type' => 'savings']);
    ($this->person)('Lerato Dube', ['salary_minor' => 2500000]);
    $draft = api('POST', 'payroll/runs', ['company_id' => $this->ekasi, 'frequency' => 'monthly', 'pay_date' => '2027-01-25'])->json('data');
    api('GET', "payroll/runs/{$draft['id']}/bank-file.csv")->assertStatus(409);
    api('POST', "payroll/runs/{$draft['id']}/finalise")->assertOk();
    expect(api('GET', "payroll/runs/{$draft['id']}/bank-file")->assertOk()->json('data'))
        ->toMatchArray(['count' => 2, 'total_minor' => 2 * 2144188, 'missing' => ['Lerato Dube'], 'reference' => 'Ekasi iT Sol Jan 27']);
    $file = api('GET', "payroll/runs/{$draft['id']}/bank-file.csv")->assertOk();
    $rows = array_map('str_getcsv', array_filter(explode("\n", (string) $file->getContent())));
    expect($file->headers->get('Cache-Control'))->toContain('no-store')
        ->and($rows[0])->toBe(['Name', 'Bank', 'Branch code', 'Account number', 'Account type', 'Amount', 'Their reference', 'Our reference'])
        ->and(collect($rows)->firstWhere(0, 'Thabo Nkosi'))->toBe(['Thabo Nkosi', 'FNB', '250655', '62012345678', 'Cheque', '21441.88', 'Ekasi iT Sol Jan 27', 'Salary E001'])
        ->and(collect($rows)->pluck(0)->all())->toContain("'=cmd|Evil");
    expect($this->ws->within(fn () => DB::table('audit_events')->where('action', 'payroll.bank_file.downloaded')->count()))->toBe(1);
});

it('keeps SARS declarations and bank files to payroll managers in their own group', function (): void {
    ($this->person)('Thabo Nkosi', ['salary_minor' => 2500000, 'bank' => 'fnb', 'bank_account' => '62012345678']);
    $run = ($this->run)('2027-01-25');
    $staff = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    actAs($this->ws, $staff);
    api('GET', 'payroll/emp201?company_id='.$this->ekasi)->assertForbidden();
    api('GET', "payroll/runs/{$run['id']}/bank-file.csv")->assertForbidden();
    $other = Workspace::create('Other Group', ['Other Co']);
    expect($other->within(fn () => DB::table('pay_submissions')->count()))->toBe(0);
    actAs($other, $other->owner);
    $this->withHeader('Origin', 'http://'.$other->host())->getJson($other->url("payroll/runs/{$run['id']}/bank-file.csv"))->assertNotFound();
});
