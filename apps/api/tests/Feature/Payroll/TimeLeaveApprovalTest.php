<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Support\Workspace;

/*
 * Sprint 38C (ADR-0107): approved timesheets and leave feed pay runs, and
 * pay runs can need approval before they're final.
 */
beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    $this->travelTo('2027-01-20 09:00:00');
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->sipho = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->finance = $this->ws->addMember('finance', 'Ekasi iT Solutions');
    actAs($this->ws, $this->ws->owner);
    $this->types = collect(api('GET', "leave/settings?company_id={$this->ekasi}")->assertOk()->json('data.types'))->keyBy('kind');
    $this->person = function (string $name, array $pay, ?string $userId = null): array {
        $staff = api('POST', 'staff', ['company_id' => $this->ekasi, 'full_name' => $name, 'job_title' => 'Installer', 'start_date' => '2026-02-01'])->json('data.record.id');
        if ($userId !== null) {
            $this->ws->within(fn () => DB::table('staff_records')->where('id', $staff)->update(['user_id' => $userId]));
        }
        $id = api('POST', 'payroll/employees', ['company_id' => $this->ekasi, 'staff_record_id' => $staff, 'frequency' => 'monthly', 'hours_per_week' => 40, 'medical_members' => 0,
            'date_of_birth' => '1990-01-01', ...$pay])->assertCreated()->json('data.id');

        return [$id, $staff];
    };
    $this->week = function (string $userId, string $monday, array $minutesByDay, string $status = 'approved'): void {
        $this->ws->within(function () use ($userId, $monday, $minutesByDay, $status): void {
            $g = $this->ws->group->id;
            DB::table('time_sheets')->insert(['id' => (string) Str::uuid7(), 'group_id' => $g, 'company_id' => $this->ekasi, 'user_id' => $userId, 'week_start' => $monday,
                'status' => $status, 'total_minutes' => array_sum($minutesByDay), 'created_at' => now(), 'updated_at' => now()]);
            foreach ($minutesByDay as $i => $m) {
                DB::table('time_entries')->insert(['id' => (string) Str::uuid7(), 'group_id' => $g, 'company_id' => $this->ekasi, 'user_id' => $userId,
                    'worked_on' => date('Y-m-d', strtotime($monday.' +'.$i.' days')), 'minutes' => $m, 'source' => 'grid', 'created_at' => now(), 'updated_at' => now()]);
            }
        });
    };
    $this->leave = function (string $staff, string $kind, string $from, string $to, string $status = 'approved', bool $endHalf = false): void {
        $this->ws->within(fn () => DB::table('leave_requests')->insert(['id' => (string) Str::uuid7(), 'group_id' => $this->ws->group->id, 'company_id' => $this->ekasi,
            'staff_record_id' => $staff, 'leave_type_id' => $this->types[$kind]['id'], 'starts_on' => $from, 'ends_on' => $to, 'end_half' => $endHalf, 'days' => 1,
            'status' => $status, 'created_at' => now(), 'updated_at' => now()]));
    };
});

it('pays hourly people their approved hours, with hours past their normal week as overtime', function (): void {
    [$e] = ($this->person)('Sipho Dlamini', ['basis' => 'hourly', 'hourly_rate_minor' => 6000], $this->sipho->id);
    ($this->week)($this->sipho->id, '2027-01-04', [540, 540, 540, 540, 540]); // 45 h: 40 normal, 5 overtime
    ($this->week)($this->sipho->id, '2027-01-11', [480, 480, 480, 480, 480]); // 40 h
    ($this->week)($this->sipho->id, '2027-01-18', [480, 480], 'submitted'); // not approved: left out
    $run = api('POST', 'payroll/runs', ['company_id' => $this->ekasi, 'frequency' => 'monthly', 'pay_date' => '2027-01-29'])->assertCreated()->json('data');
    $line = $run['lines'][0];
    // 80 h × R60 = R4 800; 5 h × R90 = R450.
    expect($line['inputs']['from_time'])->toMatchArray(['hours' => 80, 'overtime_hours' => 5, 'waiting_weeks' => ['2027-01-18']])
        ->and($line['gross_minor'])->toBe(480000 + 45000)
        ->and(collect($run['issues'])->pluck('message')->all())->toContain('1 week of timesheets not approved yet, so those hours aren’t in this pay.');
    // Typed-in hours and overtime win over the timesheets.
    $typed = api('PUT', "payroll/payslips/{$line['id']}", ['hours' => 100, 'overtime_hours' => 2])->assertOk()->json('data.lines.0');
    expect($typed['gross_minor'])->toBe(600000 + 18000);
    expect($e)->toBeString();
});

it('pays hourly people their normal day for paid leave', function (): void {
    [, $staff] = ($this->person)('Sipho Dlamini', ['basis' => 'hourly', 'hourly_rate_minor' => 6000], $this->sipho->id);
    ($this->week)($this->sipho->id, '2027-01-04', [480, 480, 480, 480, 480]);
    ($this->leave)($staff, 'annual', '2027-01-11', '2027-01-12'); // 2 days × 8 h
    $line = api('POST', 'payroll/runs', ['company_id' => $this->ekasi, 'frequency' => 'monthly', 'pay_date' => '2027-01-29'])->json('data.lines.0');
    expect($line['inputs']['from_time']['paid_leave'])->toEqual([['name' => 'Annual leave', 'days' => 2]])
        ->and($line['inputs']['from_time']['hours'])->toEqual(56)->and($line['gross_minor'])->toBe(56 * 6000);
});

it('takes a day’s pay off a salary for each day of unpaid leave, and flags leave still waiting', function (): void {
    [, $staff] = ($this->person)('Lerato Dube', ['basis' => 'salary', 'salary_minor' => 2600000]);
    ($this->leave)($staff, 'unpaid', '2027-01-14', '2027-01-15', 'approved', true); // 1.5 days
    ($this->leave)($staff, 'annual', '2027-01-25', '2027-01-26', 'pending');
    $run = api('POST', 'payroll/runs', ['company_id' => $this->ekasi, 'frequency' => 'monthly', 'pay_date' => '2027-01-29'])->json('data');
    // A day on a five-day week: R26 000 × 12 ÷ 260 = R1 200; 1.5 days = R1 800.
    expect($run['lines'][0]['gross_minor'])->toBe(2600000 - 180000)
        ->and($run['lines'][0]['payslip']['notes'])->toContain('Less 1.5 days of unpaid leave (R 1 800.00).')
        ->and(collect($run['issues'])->pluck('message')->all())->toContain('2 days of leave waiting for approval. Approve it, then work out again.');
});

it('needs approval before finalising when the company asks for it', function (): void {
    ($this->person)('Lerato Dube', ['basis' => 'salary', 'salary_minor' => 2500000]);
    api('PUT', 'payroll/settings', ['company_id' => $this->ekasi, 'pay_day' => 25, 'sdl' => 'auto', 'needs_approval' => true])->assertOk()->assertJsonPath('data.needs_approval', true);
    $run = api('POST', 'payroll/runs', ['company_id' => $this->ekasi, 'frequency' => 'monthly', 'pay_date' => '2027-01-25'])->json('data');
    expect($run['needs_approval'])->toBeTrue();
    api('POST', "payroll/runs/{$run['id']}/finalise")->assertStatus(409)->assertJsonPath('title', 'Needs approving first');
    $asked = api('POST', "payroll/runs/{$run['id']}/approval")->assertOk()->json('data');
    expect($asked['approval'])->toBe('waiting');
    api('PUT', "payroll/payslips/{$run['lines'][0]['id']}", ['overtime_hours' => 2])->assertStatus(409);
    $request = $this->ws->within(fn () => DB::table('approval_requests')->where('source_module', 'payroll')->value('id'));
    api('POST', "approvals/{$request}/decide", ['decision' => 'approve'])->assertOk();
    expect(api('GET', "payroll/runs/{$run['id']}")->json('data.approval'))->toBe('approved');
    // A change after approval needs approving again.
    api('PUT', "payroll/payslips/{$run['lines'][0]['id']}", ['overtime_hours' => 1])->assertOk()->assertJsonPath('data.approval', null);
    api('POST', "payroll/runs/{$run['id']}/finalise")->assertStatus(409);
});

it('takes back an approval request', function (): void {
    ($this->person)('Lerato Dube', ['basis' => 'salary', 'salary_minor' => 2500000]);
    $run = api('POST', 'payroll/runs', ['company_id' => $this->ekasi, 'frequency' => 'monthly', 'pay_date' => '2027-01-25'])->json('data');
    api('POST', "payroll/runs/{$run['id']}/approval")->assertOk();
    expect(api('DELETE', "payroll/runs/{$run['id']}/approval")->assertOk()->json('data.approval'))->toBeNull();
    expect($this->ws->within(fn () => DB::table('approval_requests')->where('source_module', 'payroll')->value('status')))->toBe('cancelled');
    api('POST', "payroll/runs/{$run['id']}/finalise")->assertOk(); // the company doesn't require approval
});
