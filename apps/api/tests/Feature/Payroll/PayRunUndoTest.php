<?php

declare(strict_types=1);

use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Payroll\Events\PayRunUndone;
use App\Modules\Payroll\Jobs\TellPayslipsReady;
use App\Modules\Payroll\Models\PayRun;
use App\Modules\Payroll\Notifications\PayslipReady;
use App\Modules\Payroll\Services\PayRuns;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\Support\Workspace;

/* Batch C (ADR-0171): "Undo this pay run" while nobody can have acted on it. */

beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    $this->travelTo('2027-01-20 09:00:00');
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->thabo = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    actAs($this->ws, $this->ws->owner);
    api('POST', 'accounting/books', ['company_id' => $this->ekasi, 'industry' => 'services', 'year_end_month' => 2, 'starts_on' => '2026-03-01'])->assertCreated();
    $this->person = function (string $name, ?string $userId = null): string {
        $staff = api('POST', 'staff', ['company_id' => $this->ekasi, 'full_name' => $name, 'job_title' => 'Technician', 'start_date' => '2026-02-01'])->json('data.record.id');
        if ($userId !== null) {
            $this->ws->within(fn () => DB::table('staff_records')->where('id', $staff)->update(['user_id' => $userId]));
        }

        return api('POST', 'payroll/employees', ['company_id' => $this->ekasi, 'staff_record_id' => $staff, 'frequency' => 'monthly', 'hours_per_week' => 45, 'medical_members' => 0,
            'date_of_birth' => '1988-04-12', 'basis' => 'salary', 'salary_minor' => 2500000, 'bank_account' => '62012345678', 'bank_name' => 'FNB', 'bank_branch' => '250655'])
            ->assertCreated()->json('data.id');
    };
    $this->journals = fn (): array => api('GET', 'accounting/journals?company_id='.$this->ekasi)->json('data');
});

it('undoes a run before payslips go out: a draft again, the books reversed, the same number when locked again', function (): void {
    Queue::fake([TellPayslipsReady::class]); // payslip emails are still waiting their few minutes
    ($this->person)('Thabo Nkosi', $this->thabo->id);
    $run = api('POST', 'payroll/runs', ['company_id' => $this->ekasi, 'frequency' => 'monthly', 'pay_date' => '2027-01-25'])->json('data');
    $done = api('POST', "payroll/runs/{$run['id']}/finalise")->assertOk()->json('data');
    expect($done['undo'])->toBe(['allowed' => true, 'reason' => null]);
    Queue::assertPushed(TellPayslipsReady::class, fn (TellPayslipsReady $j): bool => $j->runId === $run['id'] && $j->delay !== null);

    api('POST', "payroll/runs/{$run['id']}/undo", ['reason' => 'no'])->assertStatus(422);
    $undone = api('POST', "payroll/runs/{$run['id']}/undo", ['reason' => 'Thabo’s overtime was left out'])->assertOk()->json('data');
    expect($undone)->toMatchArray(['status' => 'draft', 'number' => 1, 'undo' => null, 'undo_count' => 1]);
    api('POST', "payroll/runs/{$run['id']}/undo", ['reason' => 'pressed twice'])->assertStatus(409);

    $payroll = collect(($this->journals)())->whereIn('kind', ['payroll', 'reversal'])->values();
    expect($payroll)->toHaveCount(2)
        ->and($payroll->firstWhere('kind', 'reversal')['memo'])->toContain('the pay run was undone');

    // The waiting payslip email sees the run isn't final any more and sends nothing.
    $job = Queue::pushed(TellPayslipsReady::class)->first();
    $job->handle(app(TenantContextManager::class), app(Organisations::class), app(PayRuns::class));
    Notification::assertNothingSentTo($this->thabo);

    // Fixed and locked again: same number, posted afresh, and now the payslip email goes.
    api('PUT', "payroll/payslips/{$undone['lines'][0]['id']}", ['overtime_hours' => 2])->assertOk();
    expect(api('POST', "payroll/runs/{$run['id']}/finalise")->assertOk()->json('data.number'))->toBe(1);
    $posted = collect(($this->journals)())->where('kind', 'payroll')->values();
    expect($posted)->toHaveCount(2);
    Queue::pushed(TellPayslipsReady::class)->last()->handle(app(TenantContextManager::class), app(Organisations::class), app(PayRuns::class));
    Notification::assertSentToTimes($this->thabo, PayslipReady::class, 1);
    // Once emailed, it can't be undone, and the reason says so.
    api('POST', "payroll/runs/{$run['id']}/undo", ['reason' => 'Another change'])->assertStatus(409)->assertJsonPath('detail', fn (string $d): bool => str_contains($d, 'Payslips were already emailed'));
});

it('refuses once the bank file is downloaded, the EMP201 submitted, or a later run exists', function (): void {
    Event::fake([PayRunUndone::class]);
    ($this->person)('Lerato Dube'); // no sign-in, so no payslip email
    $jan = api('POST', 'payroll/runs', ['company_id' => $this->ekasi, 'frequency' => 'monthly', 'pay_date' => '2027-01-25'])->json('data');
    api('POST', "payroll/runs/{$jan['id']}/finalise")->assertOk();

    $feb = api('POST', 'payroll/runs', ['company_id' => $this->ekasi, 'frequency' => 'monthly', 'pay_date' => '2027-02-25'])->json('data');
    api('POST', "payroll/runs/{$jan['id']}/undo", ['reason' => 'Wrong salary'])->assertStatus(409)->assertJsonPath('detail', fn (string $d): bool => str_contains($d, 'later pay run (February 2027)'));
    api('DELETE', "payroll/runs/{$feb['id']}")->assertNoContent();

    api('PUT', 'payroll/settings', ['company_id' => $this->ekasi, 'paye_reference' => '7000000006', 'uif_reference' => 'U000000006', 'sdl' => 'yes', 'sdl_reference' => 'L000000006', 'pay_day' => 25])->assertOk();
    api('PUT', 'payroll/emp201/2027-01', ['company_id' => $this->ekasi, 'prn' => '7000000006LC2701X01'])->assertOk();
    expect(api('GET', "payroll/runs/{$jan['id']}")->json('data.undo'))->toMatchArray(['allowed' => false])
        ->and(api('GET', "payroll/runs/{$jan['id']}")->json('data.undo.reason'))->toContain('EMP201 for January 2027');

    $this->ws->within(fn () => DB::table('pay_submissions')->delete());
    api('GET', "payroll/runs/{$jan['id']}/bank-file.csv")->assertOk();
    api('POST', "payroll/runs/{$jan['id']}/undo", ['reason' => 'Wrong salary'])->assertStatus(409)->assertJsonPath('detail', fn (string $d): bool => str_contains($d, 'bank payments file was downloaded'));
    Event::assertNotDispatched(PayRunUndone::class);
});

it('lets one of two undo presses through', function (): void {
    Queue::fake([TellPayslipsReady::class]);
    ($this->person)('Thabo Nkosi');
    $run = api('POST', 'payroll/runs', ['company_id' => $this->ekasi, 'frequency' => 'monthly', 'pay_date' => '2027-01-25'])->json('data');
    api('POST', "payroll/runs/{$run['id']}/finalise")->assertOk();
    $service = app(PayRuns::class);
    $results = asPerson($this->ws, $this->ws->owner->id, function () use ($service, $run): array {
        app('auth')->guard('web')->onceUsingId($this->ws->owner->id);
        $stale = PayRun::query()->findOrFail($run['id']);
        $first = $service->undo($stale, 'First press');
        try {
            $service->undo($stale, 'Second press'); // the same (stale) copy, as a second request would have
        } catch (ProblemException $e) {
            return [$first->status, $e->status];
        }

        return [$first->status, 200];
    });
    expect($results)->toBe(['draft', 409]);
});

it('keeps undo to the company and group', function (): void {
    ($this->person)('Thabo Nkosi');
    $run = api('POST', 'payroll/runs', ['company_id' => $this->ekasi, 'frequency' => 'monthly', 'pay_date' => '2027-01-25'])->json('data');
    api('POST', "payroll/runs/{$run['id']}/finalise")->assertOk();
    actAs($this->ws, $this->thabo);
    api('POST', "payroll/runs/{$run['id']}/undo", ['reason' => 'Let me try'])->assertForbidden();
    $other = Workspace::create('Other Group');
    actAs($other, $other->owner);
    $this->withHeader('Origin', 'http://'.$other->host())->postJson($other->url("payroll/runs/{$run['id']}/undo"), ['reason' => 'Let me try'])->assertNotFound();
});
