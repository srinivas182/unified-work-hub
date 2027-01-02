<?php

declare(strict_types=1);

use App\Modules\Audit\Models\AuditEvent;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Roles\PermissionResolver;
use App\Modules\Payroll\Models\Employee;
use App\Modules\Staff\Models\StaffRecord;
use App\Modules\Staff\Services\StaffRecords;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * Leavers: a last day set in Staff ends the person's access to that company
 * when the day is over (South African time), keeps them out of pay runs for
 * periods after it, and marks them left in Payroll. Final pay, the leave
 * pay-out and the UI-19 are not part of this yet.
 */
beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    $this->travelTo('2027-01-04 09:00:00');
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->owner = $this->ws->addMember('company_owner', 'Ekasi iT Solutions');
    $this->hr = $this->ws->addMember('hr', 'Ekasi iT Solutions');
    $this->tech = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->ws->addMember('staff', 'Julocode', $this->tech); // also works at Julocode: that stays
    actAs($this->ws, $this->owner);
    $this->person = function (string $name, ?string $userId): array {
        $record = api('POST', 'staff', ['company_id' => $this->ekasi, 'full_name' => $name, 'job_title' => 'Technician', 'start_date' => '2026-02-01'])->assertCreated()->json('data.record.id');
        if ($userId !== null) {
            $this->ws->within(fn () => StaffRecord::query()->whereKey($record)->update(['user_id' => $userId]));
        }
        $employee = api('POST', 'payroll/employees', ['company_id' => $this->ekasi, 'staff_record_id' => $record, 'frequency' => 'monthly', 'hours_per_week' => 45,
            'medical_members' => 0, 'date_of_birth' => '1990-05-05', 'basis' => 'salary', 'salary_minor' => 2000000])->assertCreated()->json('data.id');

        return [$record, $employee];
    };
    $this->membership = fn (string $company): ?Membership => $this->ws->within(fn () => Membership::query()->where('user_id', $this->tech->id)
        ->where('company_id', $this->ws->companyId($company))->first());
    $this->audits = fn (string $action): int => $this->ws->within(fn () => AuditEvent::query()->where('action', $action)->count());
});

it('ends sign-in access to the company when the last day is over, tells Payroll, and does it once', function (): void {
    [$record, $employee] = ($this->person)('Sipho Dlamini', $this->tech->id);
    ($this->person)('Lerato Mokoena', null);

    actAs($this->ws, $this->hr);
    api('POST', "staff/{$record}/leaving", ['end_date' => '2027-01-15'])->assertOk()->assertJsonPath('data.status', 'leaving');
    expect(($this->membership)('Ekasi iT Solutions')->expires_at->toIso8601String())->toBe('2027-01-15T22:00:00+00:00') // midnight SAST
        ->and(($this->membership)('Julocode')->expires_at)->toBeNull()
        ->and($this->ws->within(fn () => Employee::query()->find($employee))->last_day->toDateString())->toBe('2027-01-15')
        ->and(($this->audits)('identity.person.access_ending'))->toBe(1)
        ->and(($this->audits)('payroll.employee.last_day'))->toBe(1);

    // 23:59 on their last day (SAST): they can still work, and the sweep does nothing yet.
    $this->travelTo('2027-01-15 21:59:00');
    actAs($this->ws, $this->tech);
    expect(array_keys(api('GET', 'me')->assertOk()->json('data.permissions.companies')))->toContain($this->ekasi);
    Artisan::call('staff:leavers');
    expect(($this->audits)('staff.record.left'))->toBe(0);

    // 00:30 SAST the next day (still the 15th in UTC): Ekasi is closed to them, Julocode isn't.
    $this->travelTo('2027-01-15 22:30:00');
    app(PermissionResolver::class)->forget(); // a new request in real life
    $companies = array_keys(api('GET', 'me')->assertOk()->json('data.permissions.companies'));
    expect($companies)->not->toContain($this->ekasi)->and($companies)->toContain($this->ws->companyId('Julocode'));
    Artisan::call('staff:leavers');
    Artisan::call('staff:leavers'); // the next hour's sweep changes nothing
    expect(($this->audits)('staff.record.left'))->toBe(1)
        ->and(($this->audits)('identity.person.access_ended'))->toBe(1)
        ->and(($this->audits)('payroll.employee.left'))->toBe(1)
        ->and($this->ws->within(fn () => Employee::query()->find($employee))->status)->toBe('left')
        ->and(($this->membership)('Ekasi iT Solutions'))->not->toBeNull() // kept for the history, expired
        ->and(($this->membership)('Julocode')->expires_at)->toBeNull();

    // January's run still pays them (their last day is in it) with a reminder; February's doesn't.
    actAs($this->ws, $this->owner);
    $jan = api('POST', 'payroll/runs', ['company_id' => $this->ekasi, 'frequency' => 'monthly', 'pay_date' => '2027-01-25'])->assertCreated()->json('data');
    expect(collect($jan['lines'])->pluck('employee_id'))->toContain($employee)
        ->and(collect($jan['issues'])->pluck('message')->implode(' '))->toContain('Their last day is 15 January 2027');
    $feb = api('POST', 'payroll/runs', ['company_id' => $this->ekasi, 'frequency' => 'monthly', 'pay_date' => '2027-02-25'])->assertCreated()->json('data');
    expect(collect($feb['lines'])->pluck('employee_id'))->not->toContain($employee)->and($feb['people'])->toBe(1);
});

it('deals straight away with a last day already past, and drops them from a draft run when it is worked out again', function (): void {
    [$record, $employee] = ($this->person)('Sipho Dlamini', $this->tech->id);
    ($this->person)('Lerato Mokoena', null);
    $feb = api('POST', 'payroll/runs', ['company_id' => $this->ekasi, 'frequency' => 'monthly', 'pay_date' => '2027-02-25'])->assertCreated()->json('data');
    expect($feb['people'])->toBe(2);

    api('POST', "staff/{$record}/leaving", ['end_date' => '2027-01-03'])->assertOk()->assertJsonPath('data.status', 'left');
    expect(($this->audits)('staff.record.left'))->toBe(1)
        ->and(($this->membership)('Ekasi iT Solutions')->expires_at->isPast())->toBeTrue()
        ->and($this->ws->within(fn () => Employee::query()->find($employee))->status)->toBe('left');
    expect(api('POST', "payroll/runs/{$feb['id']}/refresh")->assertOk()->json('data.people'))->toBe(1);
});

it('lets only people who keep staff records set a last day, and handles two sweeps at once', function (): void {
    [$record] = ($this->person)('Sipho Dlamini', $this->tech->id);
    actAs($this->ws, $this->tech);
    api('POST', "staff/{$record}/leaving", ['end_date' => '2027-01-15'])->assertForbidden();
    expect(($this->membership)('Ekasi iT Solutions')->expires_at)->toBeNull();

    actAs($this->ws, $this->hr);
    api('POST', "staff/{$record}/leaving", ['end_date' => '2027-01-15'])->assertOk();
    $this->travelTo('2027-01-20 08:00:00');
    // Two workers run the sweep for the same workspace: the row lock means it happens once.
    $staff = app(StaffRecords::class);
    $n = $this->ws->within(fn () => $staff->processLeavers() + $staff->processLeavers());
    expect($n)->toBe(1)->and(($this->audits)('staff.record.left'))->toBe(1);
});
