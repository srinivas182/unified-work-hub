<?php

declare(strict_types=1);

use App\Modules\Payroll\Services\Tax\TaxYear;
use App\Support\Http\ProblemException;
use App\Support\Payroll\SarsTaxTables;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * Tax tables are data: HQ can load a new SARS year, and until it does payroll
 * carries the latest year forward as provisional, with a plain warning from
 * 1 February, instead of stopping on 1 March.
 */
function taxYearJson(int $year, int $primaryRebate): array
{
    $f = TaxYear::for(($year - 1).'-03-01')->figures; // the provisional copy, with this year's dates

    $f['rebates']['primary'] = $primaryRebate;
    $f['from'] = SarsTaxTables::from($year);
    $f['to'] = SarsTaxTables::to($year);

    return [(string) $year => $f];
}

beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    config(['uwh.payroll.tax_tables' => '']);
});

it('keeps payroll working after 1 March with last year’s tables, marked provisional, and refuses further out', function (): void {
    $y = TaxYear::for('2027-03-25');
    expect($y->year)->toBe(2028)->and($y->provisional)->toBeTrue()
        ->and($y->figures['from'])->toBe('2027-03-01')->and($y->figures['to'])->toBe('2028-02-29')
        ->and($y->figures['brackets'])->toBe(TaxYear::for('2026-06-01')->figures['brackets'])
        ->and(TaxYear::for('2026-06-01')->provisional)->toBeFalse();
    expect(fn () => TaxYear::for('2028-03-01'))->toThrow(ProblemException::class);
    expect(fn () => TaxYear::for('2026-02-28'))->toThrow(ProblemException::class);
});

it('uses a year HQ loaded instead of the provisional copy', function (): void {
    config(['uwh.payroll.tax_tables' => json_encode(taxYearJson(2028, 1800000))]);
    $y = TaxYear::for('2027-03-25');
    expect($y->provisional)->toBeFalse()->and($y->figures['rebates']['primary'])->toBe(1800000);
    // And 2029 can now be carried forward from 2028.
    expect(TaxYear::for('2028-03-25')->provisional)->toBeTrue();
});

it('ignores a broken or mismatched year from HQ rather than guessing', function (): void {
    $bad = taxYearJson(2028, 1800000);
    $bad['2028']['to'] = '2028-02-28'; // 2028 is a leap year
    $read = SarsTaxTables::parse((string) json_encode($bad + ['2029' => ['from' => '2028-03-01']]));
    expect($read['years'])->toBe([])->and($read['problems'])->toHaveCount(2);
    config(['uwh.payroll.tax_tables' => json_encode($bad)]);
    expect(TaxYear::for('2027-03-25')->provisional)->toBeTrue();
    config(['uwh.payroll.tax_tables' => 'not json']);
    expect(TaxYear::for('2026-06-01')->year)->toBe(2027);
});

it('warns payroll admins from 1 February until the new tables are loaded', function (): void {
    expect(TaxYear::notice(CarbonImmutable::parse('2027-01-31')))->toBeNull()
        ->and(TaxYear::notice(CarbonImmutable::parse('2027-02-01')))->toBe(TaxYear::PROVISIONAL_NOTICE)
        ->and(TaxYear::notice(CarbonImmutable::parse('2027-04-10')))->toBe(TaxYear::PROVISIONAL_NOTICE);
    config(['uwh.payroll.tax_tables' => json_encode(taxYearJson(2028, 1800000))]);
    expect(TaxYear::notice(CarbonImmutable::parse('2027-02-01')))->toBeNull()
        ->and(TaxYear::notice(CarbonImmutable::parse('2027-04-10')))->toBeNull();
});

it('shows the warning on payroll settings and on provisional payslips', function (): void {
    $this->travelTo('2027-02-01 07:00:00');
    $this->ws = $ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->origin = 'http://'.$ws->host();
    $ekasi = $ws->companyId('Ekasi iT Solutions');
    actAs($ws, $ws->owner);
    api('GET', 'payroll/settings?company_id='.$ekasi)->assertOk()->assertJsonPath('data.tax_tables_notice', TaxYear::PROVISIONAL_NOTICE);
    $staff = api('POST', 'staff', ['company_id' => $ekasi, 'full_name' => 'Thandi M', 'job_title' => 'Technician', 'start_date' => '2026-02-01'])->json('data.record.id');
    $e = api('POST', 'payroll/employees', ['company_id' => $ekasi, 'staff_record_id' => $staff, 'frequency' => 'monthly', 'hours_per_week' => 45, 'medical_members' => 0,
        'date_of_birth' => '1988-04-12', 'basis' => 'salary', 'salary_minor' => 2500000])->assertCreated()->json('data.id');
    $march = api('POST', "payroll/employees/{$e}/preview", ['pay_date' => '2027-03-25'])->assertOk()->json('data');
    expect($march['tax_year'])->toBe(2028)->and($march['notes'])->toContain(TaxYear::PROVISIONAL_NOTICE)->and($march['paye_minor'])->toBe(338100);
    $feb = api('POST', "payroll/employees/{$e}/preview", ['pay_date' => '2027-02-25'])->assertOk()->json('data');
    expect($feb['notes'])->not->toContain(TaxYear::PROVISIONAL_NOTICE);
    // 00:30 SAST on 1 February is still 31 January in UTC: the warning goes by South African time.
    $this->travelTo('2027-01-31 22:30:00');
    api('GET', 'payroll/settings?company_id='.$ekasi)->assertOk()->assertJsonPath('data.tax_tables_notice', TaxYear::PROVISIONAL_NOTICE);
    $this->travelTo('2027-01-31 21:30:00');
    api('GET', 'payroll/settings?company_id='.$ekasi)->assertOk()->assertJsonPath('data.tax_tables_notice', null);
});
