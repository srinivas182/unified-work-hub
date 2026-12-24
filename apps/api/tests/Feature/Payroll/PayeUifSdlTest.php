<?php

declare(strict_types=1);

use App\Modules\Payroll\Services\Tax\TaxYear;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * Sprint 37B (ADR-0103): PAYE, UIF and SDL with the 2026/27 SARS tables, and
 * overtime. Every expected amount below is worked by hand from SARS's
 * published brackets, rebates and credits (shown in the comments).
 */
beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    $this->travelTo('2027-01-04 09:00:00');
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    actAs($this->ws, $this->ws->owner);
    $this->items = collect(api('GET', 'payroll/items?company_id='.$this->ekasi)->json('data'))->keyBy('key');
    $this->person = function (array $pay, string $born = '1988-04-12', array $items = []): string {
        $staff = api('POST', 'staff', ['company_id' => $this->ekasi, 'full_name' => 'Person '.uniqid(), 'job_title' => 'Technician', 'start_date' => '2026-02-01'])->json('data.record.id');
        $e = api('POST', 'payroll/employees', ['company_id' => $this->ekasi, 'staff_record_id' => $staff, 'frequency' => 'monthly', 'hours_per_week' => 45, 'medical_members' => 0,
            'date_of_birth' => $born, ...$pay])->assertCreated()->json('data.id');
        if ($items !== []) {
            api('PUT', "payroll/employees/{$e}/items", ['items' => $items])->assertOk();
        }

        return $e;
    };
    $this->slip = fn (string $e, array $extra = []): array => api('POST', "payroll/employees/{$e}/preview", ['pay_date' => '2027-01-25', ...$extra])->assertOk()->json('data');
});

it('taxes a R25 000 monthly salary as SARS does: R3 381 PAYE and R177.12 UIF', function (): void {
    // R300 000 a year: R44 118 + 26% of R54 900 = R58 392, less the R17 820 primary rebate = R40 572, a twelfth = R3 381.00.
    $s = ($this->slip)(($this->person)(['basis' => 'salary', 'salary_minor' => 2500000]));
    expect($s)->toMatchArray(['tax_year' => 2027, 'gross_minor' => 2500000, 'paye_minor' => 338100, 'uif_employee_minor' => 17712, 'uif_employer_minor' => 17712, 'sdl_minor' => 0,
        'net_minor' => 2500000 - 338100 - 17712]);
});

it('takes off the medical scheme fees credit: R376 for each of the first two people', function (): void {
    $e = ($this->person)(['basis' => 'salary', 'salary_minor' => 2500000, 'medical_members' => 2]);
    expect(($this->slip)($e))->toMatchArray(['paye_minor' => 338100 - 75200, 'medical_credit_minor' => 75200]);
    $family = ($this->person)(['basis' => 'salary', 'salary_minor' => 2500000, 'medical_members' => 4]); // 376 + 376 + 254 + 254 = R1 260
    expect(($this->slip)($family)['paye_minor'])->toBe(338100 - 126000);
});

it('lowers taxable pay by pension, counts 80% of a travel allowance, and leaves the allowance out of UIF', function (): void {
    // Taxable R25 000 + 80% of R3 500 = R27 800 a month, R333 600 a year; pension 7.5% of basic = R1 875 a month, R22 500 a year (under 27.5%).
    // R311 100: R44 118 + 26% of R66 000 = R61 278, less R17 820 = R43 458, a twelfth = R3 621.50.
    $e = ($this->person)(['basis' => 'salary', 'salary_minor' => 2500000], '1988-04-12', [
        ['item_id' => $this->items['pension_employee']['id'], 'percent_bp' => 750], ['item_id' => $this->items['travel_allowance']['id'], 'amount_minor' => 350000],
    ]);
    $s = ($this->slip)($e);
    expect($s)->toMatchArray(['gross_minor' => 2850000, 'retirement_minor' => 187500, 'paye_minor' => 362150, 'uif_employee_minor' => 17712, 'deductions_minor' => 187500,
        'net_minor' => 2850000 - 362150 - 17712 - 187500])
        ->and(collect($s['earnings'])->pluck('sars_code')->all())->toBe(['3601', '3701']);
});

it('caps the retirement deduction at 27.5% of taxable pay', function (): void {
    // 40% pension on R25 000 = R10 000 a month; the deduction stops at 27.5% of R300 000 = R82 500 a year. Taxable R217 500 × 18% = R39 150 − R17 820 = R21 330 → R1 777.50.
    $e = ($this->person)(['basis' => 'salary', 'salary_minor' => 2500000], '1988-04-12', [['item_id' => $this->items['pension_employee']['id'], 'percent_bp' => 4000]]);
    expect(($this->slip)($e))->toMatchArray(['retirement_minor' => 687500, 'paye_minor' => 177750]);
});

it('gives the over-65 rebate, and nothing below the threshold', function (): void {
    // Born 1960: 66 by 28 February 2027. R180 000 × 18% = R32 400, less R17 820 + R9 765 = R4 815, a twelfth = R401.25. UIF 1% of R15 000.
    expect(($this->slip)(($this->person)(['basis' => 'salary', 'salary_minor' => 1500000], '1960-05-01')))->toMatchArray(['paye_minor' => 40125, 'uif_employee_minor' => 15000]);
    $low = ($this->slip)(($this->person)(['basis' => 'salary', 'salary_minor' => 700000])); // R84 000 a year, under R99 000
    expect($low['paye_minor'])->toBe(0)->and($low['notes'])->toContain('Below the tax threshold for the year, so no PAYE.');
});

it('taxes a bonus as the extra tax it adds to the year', function (): void {
    // R310 000: R44 118 + 26% of R64 900 = R60 992 − R17 820 = R43 172; R40 572 without the bonus: R2 600 more this month.
    $e = ($this->person)(['basis' => 'salary', 'salary_minor' => 2500000]);
    $s = ($this->slip)($e, ['extras' => [['item_id' => $this->items['bonus']['id'], 'amount_minor' => 1000000]]]);
    expect($s)->toMatchArray(['gross_minor' => 3500000, 'paye_minor' => 338100 + 260000, 'uif_employee_minor' => 17712]);
    api('POST', "payroll/employees/{$e}/preview", ['pay_date' => '2027-01-25', 'extras' => [['item_id' => $this->items['basic']['id'], 'amount_minor' => 1]]])->assertUnprocessable();
});

it('pays weekly hourly staff with overtime at 1.5 times and Sundays at double', function (): void {
    // R65 an hour, 40 hours = R2 600; 5 overtime hours × R97.50 = R487.50; 2 Sunday hours × R130 = R260. Gross R3 347.50.
    // A year: R174 070 × 18% = R31 332.60 − R17 820 = R13 512.60, a 52nd = R259.86. UIF 1% = R33.48 (under the weekly ceiling of R4 087.38).
    $e = ($this->person)(['basis' => 'hourly', 'hourly_rate_minor' => 6500, 'frequency' => 'weekly', 'hours_per_week' => 40]);
    $s = ($this->slip)($e, ['hours' => 40, 'overtime_hours' => 5, 'double_hours' => 2]);
    expect($s)->toMatchArray(['periods' => 52, 'gross_minor' => 334750, 'paye_minor' => 25986, 'uif_employee_minor' => 3348])
        ->and(collect($s['earnings'])->pluck('amount_minor', 'name')->all())->toBe(['Basic salary' => 260000, 'Overtime' => 74750]);
    // A salaried manager above the BCEA threshold can still be paid overtime, with a note.
    $m = ($this->person)(['basis' => 'salary', 'salary_minor' => 4800000]);
    expect(($this->slip)($m, ['overtime_hours' => 2])['notes'][0])->toContain('BCEA threshold');
});

it('charges SDL at 1% when the company pays it, and refuses pay dates without tables', function (): void {
    $e = ($this->person)(['basis' => 'salary', 'salary_minor' => 2500000]);
    api('PUT', 'payroll/settings', ['company_id' => $this->ekasi, 'pay_day' => 25, 'sdl' => 'yes'])->assertOk();
    expect(($this->slip)($e))->toMatchArray(['sdl_minor' => 25000, 'cost_minor' => 2500000 + 17712 + 25000]);
    // Auto: a payroll of R300 000 a year is under R500 000; a second person on R25 000 takes it over.
    api('PUT', 'payroll/settings', ['company_id' => $this->ekasi, 'pay_day' => 25, 'sdl' => 'auto'])->assertOk();
    expect(($this->slip)($e)['sdl_minor'])->toBe(0);
    ($this->person)(['basis' => 'salary', 'salary_minor' => 2500000]);
    expect(($this->slip)($e)['sdl_minor'])->toBe(25000);
    api('POST', "payroll/employees/{$e}/preview", ['pay_date' => '2027-03-25'])->assertUnprocessable()->assertJsonPath('title', 'Tax tables not loaded');
});

it('has the 2026/27 SARS figures', function (): void {
    $y = TaxYear::for('2026-03-01');
    expect($y->year)->toBe(2027)
        ->and($y->tax(24510000))->toBe(4411800)->and($y->tax(38310000))->toBe(7999800)->and($y->tax(53020000))->toBe(12559900)
        ->and($y->tax(69580000))->toBe(18521500)->and($y->tax(88700000))->toBe(25978300)->and($y->tax(187860000))->toBe(66633900)
        ->and($y->tax(200000000))->toBe(72096900) // R666 339 + 45% of R121 400
        ->and($y->rebates('1950-01-01'))->toBe(1782000 + 976500 + 324900)
        ->and($y->medicalCreditMonth(3))->toBe(37600 * 2 + 25400);
    // Each threshold is where tax after the rebates reaches nil.
    expect($y->tax($y->figures['thresholds']['under65']))->toBe(1782000);
});
