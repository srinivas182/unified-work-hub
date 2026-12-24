<?php

declare(strict_types=1);

use App\Modules\Payroll\Services\TaxCertificates;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * Sprint 38B (ADR-0106): the EMP501 reconciliation and IRP5/IT3(a) tax
 * certificates from final pay runs, in SARS's import file layout (BRS v25).
 */
beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    $this->travelTo('2027-03-10 09:00:00');
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->thabo = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    actAs($this->ws, $this->ws->owner);
    $this->items = collect(api('GET', 'payroll/items?company_id='.$this->ekasi)->json('data'))->keyBy('key');
    $this->settings = fn (array $more = []) => api('PUT', 'payroll/settings', ['company_id' => $this->ekasi, 'pay_day' => 25, 'paye_reference' => '7000000006',
        'uif_reference' => 'U000000006', 'sdl' => 'no', 'contact_name' => 'Muzi Gatsheni', 'contact_phone' => '011 555 0100', 'contact_email' => 'pay@ekasi.example',
        'sic7' => '62010', 'street' => '12 Vilakazi Street', 'suburb' => 'Orlando West', 'city' => 'Soweto', 'postal_code' => '1804', ...$more])->assertOk();
    $this->person = function (string $name, array $pay, ?string $userId = null): string {
        $staff = api('POST', 'staff', ['company_id' => $this->ekasi, 'full_name' => $name, 'job_title' => 'Technician', 'start_date' => '2026-02-01'])->json('data.record.id');
        if ($userId !== null) {
            $this->ws->within(fn () => DB::table('staff_records')->where('id', $staff)->update(['user_id' => $userId]));
        }

        return api('POST', 'payroll/employees', ['company_id' => $this->ekasi, 'staff_record_id' => $staff, 'frequency' => 'monthly', 'hours_per_week' => 45, 'medical_members' => 0,
            'basis' => 'salary', 'home_street' => '5 Mampuru Street', 'home_suburb' => 'Mamelodi', 'home_city' => 'Pretoria', 'home_postal_code' => '0122', ...$pay])->assertCreated()->json('data.id');
    };
    $this->pay = function (array $dates): void {
        foreach ($dates as $d) {
            $r = api('POST', 'payroll/runs', ['company_id' => $this->ekasi, 'frequency' => 'monthly', 'pay_date' => $d])->assertCreated()->json('data');
            api('POST', "payroll/runs/{$r['id']}/finalise")->assertOk();
        }
    };
});

it('lists what SARS needs before a file can be made', function (): void {
    ($this->person)('Thabo Nkosi', ['salary_minor' => 2500000, 'date_of_birth' => '1988-04-12', 'home_street' => null, 'home_postal_code' => null]);
    ($this->pay)(['2026-03-25']);
    $r = api('GET', 'payroll/emp501?company_id='.$this->ekasi.'&year=2027&kind=interim')->assertOk()->json('data');
    expect($r['ready'])->toBeFalse()
        ->and($r['employer_problems'])->toContain('PAYE reference number', 'SIC7 code (what the company does, 5 digits)')
        ->and($r['certificates'][0]['problems'])->toBe(['income tax number (PAYE was deducted)', 'home address (street and postal code)']);
    api('GET', 'payroll/emp501/file?company_id='.$this->ekasi.'&year=2027&kind=interim')->assertStatus(422);
});

it('reconciles the interim period with the EMP201s and makes the SARS import file', function (): void {
    ($this->settings)();
    ($this->person)('Thabo Sipho Nkosi', ['salary_minor' => 2500000, 'id_number' => '8804125124088', 'tax_number' => '0001339050', 'bank' => 'fnb', 'bank_account' => '62012345678',
        'bank_account_type' => 'cheque']);
    ($this->person)('Lerato Dube', ['salary_minor' => 700000, 'date_of_birth' => '1999-02-01']);
    ($this->pay)(['2026-03-25', '2026-04-24', '2026-09-25']); // September is outside the interim period
    api('PUT', 'payroll/emp201/2026-03', ['company_id' => $this->ekasi, 'prn' => '7000000006LC2603A01'])->assertOk();
    $r = api('GET', 'payroll/emp501?company_id='.$this->ekasi.'&year=2027&kind=interim')->assertOk()->json('data');
    // Thabo: R3 381 PAYE and 2 × R177.12 UIF a month; Lerato: no PAYE, R70 UIF each side.
    expect($r)->toMatchArray(['period' => '202608', 'from' => '2026-03-01', 'to' => '2026-08-31', 'due' => '2026-10-31', 'ready' => true])
        ->and($r['totals'])->toBe(['paye_minor' => 676200, 'uif_minor' => 2 * (35424 + 14000), 'sdl_minor' => 0, 'total_minor' => 676200 + 98848])
        ->and($r['declared'])->toMatchArray(['months' => 1, 'difference_minor' => 676200 + 98848 - (338100 + 49424)])
        ->and(collect($r['certificates'])->pluck('type', 'name')->all())->toBe(['Thabo Sipho Nkosi' => 'IRP5', 'Lerato Dube' => 'IT3(a)']);

    $file = api('GET', 'payroll/emp501/file?company_id='.$this->ekasi.'&year=2027&kind=interim&test=1')->assertOk();
    $lines = explode("\r\n", rtrim((string) $file->getContent(), "\r\n"));
    expect($lines)->toHaveCount(4)
        ->and($lines[0])->toStartWith('2010,"Ekasi iT Solutions",2015,"TEST",2020,7000000006,2024,"U000000006",2025,"Muzi",2036,"Gatsheni",2026,"0115550100"')
        ->and($lines[0])->toContain(',2030,2027,2031,202608,2082,"62010",2037,"N",2064,"12 Vilakazi Street"')->toEndWith(',2081,"ZA",9999')
        ->and($lines[3])->toBe('6010,3,9999');
    $thabo = $lines[1];
    expect($thabo)->toStartWith('3010,"70000000062027080000000000E001",3015,"IRP5",3020,"A",3025,2027,3030,"Nkosi",3040,"Thabo Sipho",3050,"TS",3060,8804125124088,3080,19880412,3100,0001339050')
        ->and($thabo)->toContain(',3200,12.0000,3210,2.0000,3214,"5 Mampuru Street"')
        ->and($thabo)->toContain(',3240,1,3241,"62012345678",3242,250655,')
        ->and($thabo)->toContain(',3601,50000,3699,50000,4102,6762.00,4141,708.48,4149,7470.48,9999');
    expect($lines[2])->toContain('3015,"IT3(a)",3020,"B"')->toContain(',3240,0,')->toContain(',4141,280.00,4149,280.00,4150,"01",9999')->not->toContain('4102');
    expect(strlen(TaxCertificates::certificateNumber('7000000006', 2027, 'annual', 'E-001')))->toBe(30);
});

it('reports company pension as a benefit and a deemed contribution on the annual certificate', function (): void {
    ($this->settings)();
    $e = ($this->person)('Thabo Nkosi', ['salary_minor' => 2500000, 'id_number' => '8804125124088', 'tax_number' => '0001339050']);
    api('PUT', "payroll/employees/{$e}/items", ['items' => [['item_id' => $this->items['pension_employee']['id'], 'percent_bp' => 750],
        ['item_id' => $this->items['pension_employer']['id'], 'percent_bp' => 1000]]])->assertOk();
    ($this->pay)(['2027-01-25']);
    $file = (string) api('GET', 'payroll/emp501/file?company_id='.$this->ekasi.'&year=2027&kind=annual')->assertOk()->getContent();
    // Employee 7.5% = R1 875; company 10% = R2 500 (benefit 3817, deemed paid 4001, company contribution 4472).
    expect($file)->toContain(',3601,25000,3817,2500,3699,27500,4001,4375,4472,2500,')->toContain('"LIVE"');
});

it('gives people their own tax certificate and nobody else’s', function (): void {
    ($this->settings)();
    $mine = ($this->person)('Thabo Nkosi', ['salary_minor' => 2500000, 'id_number' => '8804125124088', 'tax_number' => '0001339050'], $this->thabo->id);
    $other = ($this->person)('Lerato Dube', ['salary_minor' => 2500000, 'date_of_birth' => '1990-01-01']);
    ($this->pay)(['2026-12-24', '2027-01-25']);
    actAs($this->ws, $this->thabo);
    expect(api('GET', 'payroll/my-tax-certificates')->assertOk()->json('data'))->toBe([
        ['employee_id' => $mine, 'company' => 'Ekasi iT Solutions', 'year' => 2027, 'label' => 'Tax year March 2026 to February 2027', 'complete' => true],
    ]);
    $pdf = api('GET', "payroll/tax-certificates/{$mine}/2027")->assertOk();
    expect(str_starts_with((string) $pdf->getContent(), '%PDF'))->toBeTrue()->and($pdf->headers->get('Cache-Control'))->toContain('no-store');
    api('GET', "payroll/tax-certificates/{$other}/2027")->assertNotFound();
    api('GET', "payroll/tax-certificates/{$mine}/2026")->assertNotFound();
    api('GET', 'payroll/emp501?company_id='.$this->ekasi.'&year=2027&kind=annual')->assertForbidden();
    $o = Workspace::create('Other Group', ['Other Co']);
    actAs($o, $o->owner);
    $this->withHeader('Origin', 'http://'.$o->host())->getJson($o->url("payroll/tax-certificates/{$mine}/2027"))->assertNotFound();
});
