<?php

declare(strict_types=1);

use App\Modules\Audit\Models\AuditEvent;
use App\Modules\Payroll\Services\Identifiers;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * Sprint 37A (ADR-0102): payroll foundations: settings, earnings and
 * deductions, and people's pay with sensitive details kept safe.
 */
beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    $this->travelTo('2027-01-04 09:00:00');
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    actAs($this->ws, $this->ws->owner);
    $this->lerato = api('POST', 'staff', ['company_id' => $this->ekasi, 'full_name' => 'Lerato Mokoena', 'job_title' => 'Field technician', 'start_date' => '2026-02-01'])
        ->assertCreated()->json('data.record.id');
    $this->sipho = api('POST', 'staff', ['company_id' => $this->ekasi, 'full_name' => 'Sipho Dlamini', 'job_title' => 'Installer', 'start_date' => '2026-06-01'])
        ->assertCreated()->json('data.record.id');
    // Made-up numbers with valid check digits, put together at run time.
    $this->idNumber = '880412'.'5124088';
    $this->taxNumber = '01234'.'56782';
});

it('starts a company with South African earnings and deductions, and checks its SARS references', function (): void {
    $items = api('GET', 'payroll/items?company_id='.$this->ekasi)->assertOk()->json('data');
    $by = collect($items)->keyBy('key');
    expect($by['basic'])->toMatchArray(['kind' => 'earning', 'sars_code' => '3601', 'system' => true])
        ->and($by['travel_allowance'])->toMatchArray(['sars_code' => '3701', 'taxable_bp' => 8000])
        ->and($by['pension_employee'])->toMatchArray(['kind' => 'deduction', 'reduces_tax' => true, 'calc' => 'percent'])
        ->and($by['medical_aid_employer']['kind'])->toBe('employer')
        ->and(array_column($items, 'kind'))->toBe(array_merge(array_fill(0, 6, 'earning'), array_fill(0, 5, 'deduction'), array_fill(0, 2, 'employer')));

    api('PUT', 'payroll/settings', ['company_id' => $this->ekasi, 'pay_day' => 25, 'paye_reference' => '1234567890', 'sdl' => 'auto'])->assertUnprocessable()
        ->assertJsonPath('detail', 'A PAYE reference is 10 digits starting with 7.');
    api('PUT', 'payroll/settings', ['company_id' => $this->ekasi, 'pay_day' => 25, 'paye_reference' => '7123456789', 'uif_reference' => 'u123456789', 'sdl_reference' => 'L123456789', 'sdl' => 'yes'])
        ->assertOk()->assertJsonPath('data.uif_reference', 'U123456789');

    $union = api('POST', 'payroll/items', ['company_id' => $this->ekasi, 'kind' => 'deduction', 'name' => 'Union fees', 'taxable_bp' => 10000, 'uif' => false, 'reduces_tax' => false, 'calc' => 'fixed'])
        ->assertCreated()->json('data');
    expect($union['key'])->toStartWith('custom-');
    api('POST', 'payroll/items', ['company_id' => $this->ekasi, 'kind' => 'deduction', 'name' => 'union FEES', 'taxable_bp' => 10000, 'uif' => false, 'reduces_tax' => false, 'calc' => 'fixed'])
        ->assertUnprocessable();
    api('PUT', 'payroll/items/'.$by['basic']['id'], ['company_id' => $this->ekasi, 'name' => 'Basic pay', 'taxable_bp' => 10000, 'uif' => true, 'reduces_tax' => false, 'calc' => 'fixed', 'archived' => true])
        ->assertStatus(409);
    api('PUT', 'payroll/items/'.$by['basic']['id'], ['company_id' => $this->ekasi, 'name' => 'Basic pay', 'taxable_bp' => 10000, 'uif' => true, 'reduces_tax' => false, 'calc' => 'fixed'])
        ->assertOk()->assertJsonPath('data.name', 'Basic pay');
});

it('puts staff on the payroll with checked numbers, keeps them encrypted and shows only the last four digits', function (): void {
    $list = api('GET', 'payroll/employees?company_id='.$this->ekasi)->assertOk()->json('data');
    expect(array_column($list['not_on_payroll'], 'name'))->toBe(['Lerato Mokoena', 'Sipho Dlamini'])->and($list['employees'])->toBe([]);

    $pay = ['company_id' => $this->ekasi, 'staff_record_id' => $this->lerato, 'basis' => 'salary', 'frequency' => 'monthly', 'salary_minor' => 2500000, 'hours_per_week' => 45, 'medical_members' => 2];
    api('POST', 'payroll/employees', [...$pay, 'id_number' => '8804125124089'])->assertUnprocessable()->assertJsonPath('detail', 'That ID number doesn’t look right. It has 13 digits; check it on the ID card or book.');
    api('POST', 'payroll/employees', [...$pay, 'tax_number' => '0123456789', 'id_number' => $this->idNumber])->assertUnprocessable();
    api('POST', 'payroll/employees', $pay)->assertUnprocessable()->assertJsonPath('detail', 'Give the ID number or the date of birth. The tax rebate depends on age.');
    $e = api('POST', 'payroll/employees', [...$pay, 'tax_number' => $this->taxNumber, 'id_number' => $this->idNumber, 'bank' => 'fnb', 'bank_account' => '6200 0004 417', 'bank_account_type' => 'cheque'])
        ->assertCreated()->json('data');
    expect($e)->toMatchArray(['employee_number' => 'E001', 'name' => 'Lerato Mokoena', 'id_last4' => '4088', 'date_of_birth' => '1988-04-12', 'has_tax_number' => true,
        'bank_name' => 'FNB', 'bank_last4' => '4417', 'bank_branch' => '250655', 'missing' => ['home address']])
        ->and(json_encode($e))->not->toContain($this->idNumber)->not->toContain($this->taxNumber)->not->toContain('62000004417');
    $raw = $this->ws->within(fn () => DB::table('pay_employees')->first());
    expect((string) $raw->id_number)->not->toContain('880412')->and((string) $raw->bank_account)->not->toContain('6200');
    api('POST', 'payroll/employees', [...$pay, 'date_of_birth' => '1990-01-01'])->assertStatus(409);

    // Changing pay leaves the stored numbers alone when they aren't resent, and the audit says what changed without the values.
    api('PUT', 'payroll/employees/'.$e['id'], ['basis' => 'salary', 'frequency' => 'monthly', 'salary_minor' => 2650000, 'hours_per_week' => 45, 'medical_members' => 3])
        ->assertOk()->assertJsonPath('data.has_tax_number', true)->assertJsonPath('data.salary_minor', 2650000);
    $audit = $this->ws->within(fn () => AuditEvent::query()->where('action', 'payroll.employee.changed')->latest('id')->first());
    expect($audit?->changes['after']['changed'])->toBe(['salary_minor', 'medical_members'])->and(json_encode($audit?->changes))->not->toContain('2650000');

    $sipho = api('POST', 'payroll/employees', ['company_id' => $this->ekasi, 'staff_record_id' => $this->sipho, 'basis' => 'hourly', 'frequency' => 'weekly', 'hourly_rate_minor' => 6500,
        'hours_per_week' => 40, 'medical_members' => 0, 'date_of_birth' => '1999-07-15'])->assertCreated()->json('data');
    expect($sipho)->toMatchArray(['employee_number' => 'E002', 'basis' => 'hourly', 'missing' => ['tax number', 'bank account', 'home address']]);
});

it('sets someone’s regular earnings and deductions as amounts or a percentage of basic', function (): void {
    $e = api('POST', 'payroll/employees', ['company_id' => $this->ekasi, 'staff_record_id' => $this->lerato, 'basis' => 'salary', 'frequency' => 'monthly', 'salary_minor' => 2500000,
        'hours_per_week' => 45, 'medical_members' => 2, 'id_number' => $this->idNumber])->assertCreated()->json('data');
    $by = collect(api('GET', 'payroll/items?company_id='.$this->ekasi)->json('data'))->keyBy('key');
    api('PUT', "payroll/employees/{$e['id']}/items", ['items' => [['item_id' => $by['basic']['id'], 'amount_minor' => 1]]])->assertUnprocessable();
    api('PUT', "payroll/employees/{$e['id']}/items", ['items' => [['item_id' => $by['pension_employee']['id'], 'amount_minor' => 50000]]])->assertUnprocessable()
        ->assertJsonPath('detail', 'Give Pension fund as a percentage of basic, up to 100%.');
    $shown = api('PUT', "payroll/employees/{$e['id']}/items", ['items' => [
        ['item_id' => $by['travel_allowance']['id'], 'amount_minor' => 350000], ['item_id' => $by['pension_employee']['id'], 'percent_bp' => 750],
        ['item_id' => $by['medical_aid']['id'], 'amount_minor' => 420000],
    ]])->assertOk()->json('data.items');
    expect(collect($shown)->pluck('percent_bp', 'name')->all())->toBe(['Travel allowance' => null, 'Pension fund' => 750, 'Medical aid' => null]);
});

it('knows real ID and tax numbers from wrong ones', function (): void {
    expect(Identifiers::idNumber($this->idNumber))->toBeTrue()->and(Identifiers::idNumber('8813125124088'))->toBeFalse()
        ->and(Identifiers::birthDate('0501015800086', CarbonImmutable::parse('2027-01-04')))->toBe('2005-01-01')
        ->and(Identifiers::birthDate('2901015800085', CarbonImmutable::parse('2027-01-04')))->toBe('1929-01-01')
        ->and(Identifiers::taxNumber($this->taxNumber))->toBeTrue()->and(Identifiers::taxNumber('5123456786'))->toBeFalse();
});

it('keeps pay to the people who manage payroll, and each company to itself', function (): void {
    $e = api('POST', 'payroll/employees', ['company_id' => $this->ekasi, 'staff_record_id' => $this->lerato, 'basis' => 'salary', 'frequency' => 'monthly', 'salary_minor' => 2500000,
        'hours_per_week' => 45, 'medical_members' => 0, 'date_of_birth' => '1990-01-01'])->assertCreated()->json('data');
    $staff = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    actAs($this->ws, $staff);
    api('GET', 'payroll/employees?company_id='.$this->ekasi)->assertForbidden();
    api('GET', 'payroll/employees/'.$e['id'])->assertForbidden();
    $julo = $this->ws->addMember('finance', 'Julocode');
    actAs($this->ws, $julo);
    api('GET', 'payroll/employees?company_id='.$this->ekasi)->assertForbidden();
    api('GET', 'payroll/employees/'.$e['id'])->assertNotFound(); // row-level security
    $other = Workspace::create('Other Group', ['Other Co']);
    expect($other->within(fn () => DB::table('pay_employees')->count()))->toBe(0)->and($other->within(fn () => DB::table('pay_items')->count()))->toBe(0);
});
