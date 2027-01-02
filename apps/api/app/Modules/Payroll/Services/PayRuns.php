<?php

declare(strict_types=1);

namespace App\Modules\Payroll\Services;

use App\Modules\Approvals\Contracts\ApprovalRequests;
use App\Modules\Approvals\Events\ApprovalDecided;
use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Contracts\People;
use App\Modules\Leave\Contracts\LeaveForPay;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Payroll\Events\PayRunFinalised;
use App\Modules\Payroll\Events\PayRunUndone;
use App\Modules\Payroll\Jobs\TellPayslipsReady;
use App\Modules\Payroll\Models\Employee;
use App\Modules\Payroll\Models\PayRun;
use App\Modules\Payroll\Models\PayRunLine;
use App\Modules\Payroll\Models\PaySettings;
use App\Modules\Payroll\Models\PaySubmission;
use App\Modules\Payroll\Notifications\PayslipReady;
use App\Modules\Payroll\Permissions;
use App\Modules\Payroll\Services\Tax\PayCalculator;
use App\Modules\Staff\Contracts\StaffDirectory;
use App\Modules\Time\Contracts\ApprovedTime;
use App\Support\Dates\SaDate;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Pay runs (Sprint 37C, ADR-0104): everyone paid on a frequency for one
 * period, worked out with the pay calculator, changed while a draft (hours,
 * overtime, once-off amounts), then finalised: numbered, locked, posted to
 * the books and each person's payslip ready on the web and phone.
 *
 * @phpstan-import-type Payslip from PayCalculator
 *
 * @phpstan-type Inputs array{hours?: int|null, overtime_hours?: float, double_hours?: float, extras?: list<array{item_id: string, amount_minor: int}>, from_time?: array<string, mixed>}
 */
final readonly class PayRuns
{
    public function __construct(
        private PayrollAccess $access,
        private PayPreview $calculator,
        private StaffDirectory $staff,
        private AuditTrail $audit,
        private TenantContextManager $tenancy,
        private People $people,
        private Organisations $organisations,
        private ApprovedTime $time,
        private LeaveForPay $leave,
        private ApprovalRequests $approvals,
        private PayrollSetup $setup,
    ) {}

    /** @return list<PayRun> */
    public function list(string $companyId): array
    {
        $this->access->assert(Permissions::MANAGE, $companyId, 'Only people who manage payroll can see pay runs.');

        return array_values(PayRun::query()->withCount('lines')->where('company_id', $companyId)->orderByDesc('pay_date')->limit(60)->get()->all());
    }

    /** Start a pay run for everyone paid on this frequency, for the period that ends on (or contains) the pay date. */
    public function create(string $companyId, string $frequency, string $payDate): PayRun
    {
        $this->access->assert(Permissions::MANAGE, $companyId, 'Only people who manage payroll can run payroll.');
        [$start, $end, $label] = self::period($frequency, $payDate);
        if (PayRun::query()->where('company_id', $companyId)->where('frequency', $frequency)->whereDate('period_end', $end)->exists()) {
            throw new ProblemException(409, 'run-exists', 'Already started', 'There’s already a pay run for '.$label.'. Open it from the list.');
        }
        $people = self::payable($companyId, $frequency, $start)->orderBy('employee_number')->get();
        if ($people->isEmpty()) {
            throw new ProblemException(422, 'nobody', 'Nobody to pay', 'Nobody is paid '.($frequency === 'monthly' ? 'monthly' : ($frequency === 'weekly' ? 'weekly' : 'every two weeks')).'. Check their pay details under People.');
        }

        return DB::transaction(function () use ($companyId, $frequency, $payDate, $start, $end, $label, $people): PayRun {
            $run = PayRun::query()->create(['company_id' => $companyId, 'frequency' => $frequency, 'period_start' => $start, 'period_end' => $end, 'pay_date' => $payDate,
                'label' => $label, 'status' => 'draft', 'created_by' => $this->access->userId()]);
            $sdl = $this->calculator->sdlLiable($companyId, $payDate);
            foreach ($people as $e) {
                $this->writeLine($run, $e, [], fresh: true, sdlLiable: $sdl);
            }
            $this->totals($run);
            $this->audit->record('payroll.run.created', 'pay_run', $run->id, $companyId, ['after' => ['label' => $label, 'people' => $people->count()]]);

            return $run;
        });
    }

    /**
     * Everyone to pay on this frequency for a period starting on this day: active
     * people, less anyone whose last day is before the period. A leaver is still
     * paid in the period their last day falls in.
     *
     * @return Builder<Employee>
     */
    private static function payable(string $companyId, string $frequency, string $periodStart): Builder
    {
        return Employee::query()->where('company_id', $companyId)->where('frequency', $frequency)
            ->where(fn (Builder $q) => $q->whereNull('last_day')->where('status', 'active')->orWhere(fn (Builder $q) => $q->whereNotNull('last_day')->whereDate('last_day', '>=', $periodStart)));
    }

    /** @return array<string, mixed> the run with each person's payslip, and anything to sort out before paying */
    public function show(PayRun $run): array
    {
        $this->access->assert(Permissions::MANAGE, $run->company_id, 'Only people who manage payroll can see pay runs.');
        $lines = PayRunLine::query()->where('run_id', $run->id)->orderBy('employee_number')->get();
        $people = Employee::query()->whereIn('id', $lines->pluck('employee_id'))->get()->keyBy('id');
        $previous = $this->previousNet($run);
        $issues = [];
        foreach ($lines as $l) {
            $before = $previous[$l->employee_id] ?? null;
            if ($run->status === 'draft' && $before !== null && $before > 0 && abs($l->net_minor - $before) * 4 > $before) {
                $issues[] = ['line_id' => $l->id, 'name' => $l->name, 'blocking' => false,
                    'message' => 'Take-home is '.($l->net_minor > $before ? 'up' : 'down').' more than a quarter on last time. Check it’s meant to be.'];
            }
            $e = $people[$l->employee_id] ?? null;
            if ($l->net_minor < 0) {
                $issues[] = ['line_id' => $l->id, 'name' => $l->name, 'blocking' => true, 'message' => 'Deductions are more than the pay.'];
            }
            if ($e !== null && $e->bank_account === null) {
                $issues[] = ['line_id' => $l->id, 'name' => $l->name, 'blocking' => false, 'message' => 'No bank account: pay them another way, or add it under People.'];
            }
            $auto = [...['waiting_weeks' => [], 'waiting_leave_days' => 0, 'linked' => false, 'hours' => null], ...($l->inputs['from_time'] ?? [])];
            if ($run->status === 'draft' && ($auto['waiting_weeks'] ?? []) !== []) {
                $n = count($auto['waiting_weeks']);
                $issues[] = ['line_id' => $l->id, 'name' => $l->name, 'blocking' => false,
                    'message' => $n.' '.($n === 1 ? 'week' : 'weeks').' of timesheets not approved yet, so those hours aren’t in this pay.'];
            }
            if ($run->status === 'draft' && (float) ($auto['waiting_leave_days'] ?? 0) > 0) {
                $issues[] = ['line_id' => $l->id, 'name' => $l->name, 'blocking' => false,
                    'message' => rtrim(rtrim(number_format((float) $auto['waiting_leave_days'], 1, '.', ''), '0'), '.').' days of leave waiting for approval. Approve it, then work out again.'];
            }
            if ($run->status === 'draft' && ($auto['linked'] ?? false) && $e?->basis === 'hourly' && ! isset($l->inputs['hours']) && (float) ($auto['hours'] ?? 0) === 0.0) {
                $issues[] = ['line_id' => $l->id, 'name' => $l->name, 'blocking' => false, 'message' => 'No approved hours this period. Type their hours, or approve their timesheets.'];
            }
            if ($run->status === 'draft' && $e?->last_day !== null && $e->last_day->lte($run->period_end)) {
                $issues[] = ['line_id' => $l->id, 'name' => $l->name, 'blocking' => false,
                    'message' => 'Their last day is '.$e->last_day->format('j F Y').'. Check their final pay: part of the period, leave owed and notice pay aren’t worked out for you yet.'];
            }
            if ($e !== null && $e->tax_number === null) {
                $issues[] = ['line_id' => $l->id, 'name' => $l->name, 'blocking' => false, 'message' => 'No tax number yet: SARS needs it on their IRP5.'];
            }
        }

        return [...self::summary($run), 'lines' => array_values($lines->map(static fn (PayRunLine $l): array => ['id' => $l->id, 'employee_id' => $l->employee_id,
            'employee_number' => $l->employee_number, 'name' => $l->name, 'inputs' => $l->inputs, 'payslip' => $l->payslip, 'gross_minor' => $l->gross_minor, 'net_minor' => $l->net_minor,
            'previous_net_minor' => $previous[$l->employee_id] ?? null])->all()),
            'issues' => $issues, 'needs_approval' => (bool) $this->setup->settings($run->company_id)->needs_approval,
            // Batch C: whether "Undo this pay run" is offered, or why not.
            'undo' => $run->status === 'finalised' ? ['allowed' => ($why = $this->undoProblem($run)) === null, 'reason' => $why] : null];
    }

    /**
     * Change one person's hours, overtime or once-off amounts, and work their pay out again.
     *
     * @param  Inputs  $inputs
     */
    public function updateLine(PayRunLine $line, array $inputs): PayRun
    {
        $run = PayRun::query()->findOrFail($line->run_id);
        $this->access->assert(Permissions::MANAGE, $run->company_id, 'Only people who manage payroll can change pay runs.');
        $this->assertChangeable($run);
        $e = Employee::query()->findOrFail($line->employee_id);
        DB::transaction(function () use ($run, $e, $inputs): void {
            $this->writeLine($run, $e, $inputs);
            $this->totals($run);
        });
        $this->audit->record('payroll.payslip.changed', 'pay_run', $run->id, $run->company_id, ['after' => ['employee_number' => $e->employee_number]]);

        return $run->refresh();
    }

    /** Work everyone out again (after pay details changed), adding anyone new on this frequency. */
    public function refresh(PayRun $run): PayRun
    {
        $this->access->assert(Permissions::MANAGE, $run->company_id, 'Only people who manage payroll can change pay runs.');
        $this->assertChangeable($run);
        DB::transaction(function () use ($run): void {
            $existing = PayRunLine::query()->where('run_id', $run->id)->get()->keyBy('employee_id');
            $sdl = $this->calculator->sdlLiable($run->company_id, $run->pay_date->toDateString());
            $payable = self::payable($run->company_id, $run->frequency, $run->period_start->toDateString())->get();
            foreach ($payable as $e) {
                $this->writeLine($run, $e, $existing[$e->id]->inputs ?? [], sdlLiable: $sdl);
            }
            // Someone whose last day is now before this period isn't paid in it.
            PayRunLine::query()->where('run_id', $run->id)->whereNotIn('employee_id', $payable->pluck('id')->all())->delete();
            $this->totals($run);
        });
        $this->audit->record('payroll.run.refreshed', 'pay_run', $run->id, $run->company_id, ['after' => ['label' => $run->label]]);

        return $run->refresh();
    }

    public function remove(PayRun $run): void
    {
        $this->access->assert(Permissions::MANAGE, $run->company_id, 'Only people who manage payroll can change pay runs.');
        self::assertDraft($run);
        if ($run->approval_status === 'waiting' && $run->approval_request_id !== null) {
            $this->approvals->withdraw($run->approval_request_id);
        }
        $this->audit->record('payroll.run.removed', 'pay_run', $run->id, $run->company_id, ['before' => ['label' => $run->label]]);
        $run->delete();
    }

    /** Lock the run: numbered, payslips final, posted to the books. */
    public function finalise(PayRun $run): PayRun
    {
        $this->access->assert(Permissions::MANAGE, $run->company_id, 'Only people who manage payroll can finalise pay runs.');
        self::assertDraft($run);
        if ($this->setup->settings($run->company_id)->needs_approval && $run->approval_status !== 'approved') {
            throw new ProblemException(409, 'needs-approval', 'Needs approving first', $run->approval_status === 'waiting'
                ? 'It’s waiting for approval. You can finalise once it’s approved.' : 'Your company approves pay runs before they’re final. Ask for approval first.');
        }
        DB::transaction(function () use (&$run): void {
            PaySettings::query()->where('company_id', $run->company_id)->lockForUpdate()->first(); // one finaliser at a time per company
            // A double tap or a second admin: whoever waited sees it's already final and stops here.
            $run = PayRun::query()->whereKey($run->id)->lockForUpdate()->firstOrFail();
            self::assertDraft($run);
            $lines = PayRunLine::query()->where('run_id', $run->id)->get();
            if ($lines->contains(fn (PayRunLine $l): bool => $l->net_minor < 0)) {
                throw new ProblemException(422, 'negative-pay', 'Someone’s pay is below nil', 'Lower a deduction for the people marked before finalising.');
            }
            // A run that was undone keeps its number, so numbers never have gaps (ADR-0171).
            $number = $run->number ?? (int) PayRun::query()->where('company_id', $run->company_id)->max('number') + 1;
            // The books entry's source: the run itself the first time, a fresh id after an undo (the old entry stays, reversed).
            $ref = $run->undo_count === 0 ? $run->id : (string) Str::uuid7();
            $run->update(['status' => 'finalised', 'number' => $number, 'finalised_by' => $this->access->userId(), 'finalised_at' => Carbon::now(), 'posting_ref' => $ref]);
            $this->audit->record('payroll.run.finalised', 'pay_run', $run->id, $run->company_id, ['after' => ['label' => $run->label, 'number' => $number, 'people' => $lines->count()]]);
            $uifEe = (int) $lines->sum(fn (PayRunLine $l): int => (int) $l->payslip['uif_employee_minor']);
            $uifEr = (int) $lines->sum(fn (PayRunLine $l): int => (int) $l->payslip['uif_employer_minor']);
            $group = (string) $this->tenancy->current()?->groupId;
            // Payslip emails wait a few minutes, so a mistake can still be undone (ADR-0171).
            DB::afterCommit(fn () => TellPayslipsReady::dispatch($group, $run->id, $ref)->delay(now()->addMinutes((int) config('uwh.payroll.payslip_delay_minutes', 10))));
            DB::afterCommit(fn () => PayRunFinalised::dispatch($group, $run->company_id, $run->id, $run->label, $run->pay_date->toDateString(), $run->gross_minor, $run->paye_minor,
                $uifEe, $uifEr, $run->sdl_minor, $run->deductions_minor, $run->employer_minor, $run->net_minor, $ref));
        });

        return $run->refresh();
    }

    /**
     * Undo a finalised pay run (ADR-0171): it's a draft again, its books entry is reversed,
     * and it needs approving again if the company approves pay runs. Only while nobody can
     * have acted on it: no payslip emails sent, no bank file downloaded, no EMP201 submitted
     * for its month, and no later run of the same kind.
     */
    public function undo(PayRun $run, string $reason): PayRun
    {
        $this->access->assert(Permissions::MANAGE, $run->company_id, 'Only people who manage payroll can undo pay runs.');
        $reason = trim(strip_tags($reason));
        if (mb_strlen($reason) < 5) {
            throw new ProblemException(422, 'validation', 'Say why', 'Say why you’re undoing it, for example “Sipho’s overtime was wrong”.');
        }
        DB::transaction(function () use (&$run, $reason): void {
            PaySettings::query()->where('company_id', $run->company_id)->lockForUpdate()->first(); // one at a time per company, as finalising
            // A double tap: whoever waited sees it's a draft already and stops here.
            $run = PayRun::query()->whereKey($run->id)->lockForUpdate()->firstOrFail();
            $problem = $this->undoProblem($run);
            if ($problem !== null) {
                throw new ProblemException(409, 'cannot-undo', 'It can’t be undone', $problem);
            }
            $ref = $run->posting_ref ?? $run->id;
            $run->update(['status' => 'draft', 'finalised_by' => null, 'finalised_at' => null, 'posting_ref' => null, 'undo_count' => $run->undo_count + 1,
                'approval_status' => null, 'approval_request_id' => null, 'approval_decided_at' => null]);
            $this->audit->record('payroll.run.undone', 'pay_run', $run->id, $run->company_id, ['after' => ['label' => $run->label, 'number' => $run->number, 'reason' => $reason]]);
            $group = (string) $this->tenancy->current()?->groupId;
            DB::afterCommit(fn () => PayRunUndone::dispatch($group, $run->company_id, $run->id, $run->label, $ref, $reason));
        });

        return $run->refresh();
    }

    /** Why a run can't be undone now, in plain words, or null when it can. */
    public function undoProblem(PayRun $run): ?string
    {
        $instead = ' Put it right on the next pay run instead, with a once-off earning or deduction.';
        if ($run->status !== 'finalised') {
            return 'It isn’t final yet, so there’s nothing to undo.';
        }
        if ($run->payslips_sent_at !== null) {
            return 'Payslips were already emailed to staff on '.$run->payslips_sent_at->setTimezone(SaDate::TIMEZONE)->format('j F 	 H:i').'.'.$instead;
        }
        if ($run->bank_file_at !== null) {
            return 'The bank payments file was downloaded on '.$run->bank_file_at->setTimezone(SaDate::TIMEZONE)->format('j F 	 H:i').', so people may already be paid.'.$instead;
        }
        if (PaySubmission::query()->where('company_id', $run->company_id)->where('kind', 'emp201')->where('period', $run->pay_date->format('Y-m'))->exists()) {
            return 'The EMP201 for '.$run->pay_date->format('F Y').' was already submitted to SARS.'.$instead;
        }
        $later = PayRun::query()->where('company_id', $run->company_id)->where('frequency', $run->frequency)->whereKeyNot($run->id)
            ->whereDate('period_end', '>', $run->period_end->toDateString())->orderBy('period_end')->first();
        if ($later instanceof PayRun) {
            return 'There’s a later pay run ('.$later->label.'). Only the latest one can be undone.';
        }

        return null;
    }

    /**
     * "Your payslip is ready", once, for the current finalising of a run (TellPayslipsReady).
     * Nothing happens if the run was undone since.
     */
    public function tellPayslipsReady(string $runId, string $postingRef): void
    {
        $tell = DB::transaction(function () use ($runId, $postingRef): ?array {
            $run = PayRun::query()->whereKey($runId)->lockForUpdate()->first();
            if (! $run instanceof PayRun || $run->status !== 'finalised' || ($run->posting_ref ?? $run->id) !== $postingRef || $run->payslips_sent_at !== null) {
                return null;
            }
            $users = $this->payslipUsers(array_values(PayRunLine::query()->where('run_id', $run->id)->pluck('employee_id')->map(fn ($id): string => (string) $id)->all()));
            if ($users === []) {
                return null;
            }
            $run->update(['payslips_sent_at' => Carbon::now()]);

            return [$run, $users];
        });
        if ($tell !== null) {
            $this->tellPeople($tell[0], $tell[1]);
        }
    }

    public function find(string $id): PayRun
    {
        return PayRun::query()->find($id) ?? throw new ProblemException(404, 'not-found', 'Not found', 'That pay run isn’t here.');
    }

    public function line(string $id): PayRunLine
    {
        return PayRunLine::query()->find($id) ?? throw new ProblemException(404, 'not-found', 'Not found', 'That payslip isn’t here.');
    }

    /** @return array<string, mixed> */
    public static function summary(PayRun $r): array
    {
        return ['id' => $r->id, 'company_id' => $r->company_id, 'frequency' => $r->frequency, 'label' => $r->label, 'period_start' => $r->period_start->toDateString(),
            'period_end' => $r->period_end->toDateString(), 'pay_date' => $r->pay_date->toDateString(), 'status' => $r->status, 'number' => $r->number,
            'gross_minor' => $r->gross_minor, 'paye_minor' => $r->paye_minor, 'uif_minor' => $r->uif_minor, 'sdl_minor' => $r->sdl_minor, 'deductions_minor' => $r->deductions_minor,
            'employer_minor' => $r->employer_minor, 'net_minor' => $r->net_minor, 'cost_minor' => $r->gross_minor + $r->employer_minor + $r->sdl_minor + intdiv($r->uif_minor, 2),
            'finalised_at' => $r->finalised_at?->toIso8601String(),
            'payslips_sent_at' => $r->payslips_sent_at?->toIso8601String(), 'bank_file_at' => $r->bank_file_at?->toIso8601String(), 'undo_count' => $r->undo_count,
            'people' => $r->lines_count ?? PayRunLine::query()->where('run_id', $r->id)->count(), 'approval' => $r->approval_status];
    }

    /**
     * The period a pay date belongs to: the calendar month, or the week or fortnight that ends on the pay date.
     *
     * @return array{0: string, 1: string, 2: string}
     */
    public static function period(string $frequency, string $payDate): array
    {
        $d = CarbonImmutable::parse($payDate);

        return match ($frequency) {
            'weekly' => [$d->subDays(6)->toDateString(), $d->toDateString(), 'Week ending '.$d->format('j F Y')],
            'fortnightly' => [$d->subDays(13)->toDateString(), $d->toDateString(), 'Fortnight ending '.$d->format('j F Y')],
            default => [$d->startOfMonth()->toDateString(), $d->endOfMonth()->toDateString(), $d->format('F Y')],
        };
    }

    /**
     * Each person's take-home on the last finalised run of the same frequency, for "changed since last time".
     *
     * @return array<string, int>
     */
    private function previousNet(PayRun $run): array
    {
        $last = PayRun::query()->where('company_id', $run->company_id)->where('frequency', $run->frequency)->where('status', 'finalised')
            ->whereDate('period_end', '<', $run->period_end->toDateString())->orderByDesc('period_end')->first();

        return $last === null ? [] : PayRunLine::query()->where('run_id', $last->id)->pluck('net_minor', 'employee_id')->map(fn ($v): int => (int) $v)->all();
    }

    /**
     * The sign-ins of the people in a run.
     *
     * @param  list<string>  $employeeIds
     * @return list<string>
     */
    private function payslipUsers(array $employeeIds): array
    {
        $records = Employee::query()->whereIn('id', $employeeIds)->pluck('staff_record_id')->all();

        return array_values(array_filter(array_map(fn (string $id): ?string => $this->staff->find($id)?->userId, $records)));
    }

    /** @param  list<string>  $users */
    private function tellPeople(PayRun $run, array $users): void
    {
        $host = $this->organisations->companyHost($run->company_id) ?? $this->organisations->currentGroup()->primaryHost ?? '';
        $port = config('uwh.web.port');
        $url = (string) config('uwh.web.scheme', 'https').'://'.$host.(is_numeric($port) ? ':'.$port : '').'/my-payslips';
        $this->people->notify($users, (new PayslipReady($run->label, $run->pay_date->format('j F Y'), $url))->withBrand($this->organisations->mailBrand($run->company_id)));
    }

    /** @param  Inputs  $inputs */
    private function writeLine(PayRun $run, Employee $e, array $inputs, bool $fresh = false, ?bool $sdlLiable = null): void
    {
        unset($inputs['from_time']);
        $ref = $this->staff->find($e->staff_record_id);
        $auto = $this->fromTimeAndLeave($run, $e, $ref?->userId);
        $time = array_filter([
            'hours' => $inputs['hours'] ?? $auto['hours'], 'overtime_hours' => (float) ($inputs['overtime_hours'] ?? $auto['overtime_hours'] ?? 0),
            'double_hours' => (float) ($inputs['double_hours'] ?? 0), 'unpaid_days' => $auto['unpaid_days'],
        ], static fn ($v): bool => $v !== null && $v !== 0.0);
        $slip = $this->calculator->calculate($e, $run->pay_date->toDateString(), $inputs['extras'] ?? [], $time, $sdlLiable);
        $values = ['company_id' => $run->company_id, 'employee_number' => $e->employee_number,
            'name' => $ref->name ?? $e->employee_number, 'inputs' => [...$inputs, 'from_time' => $auto], 'payslip' => $slip,
            'gross_minor' => $slip['gross_minor'], 'net_minor' => $slip['net_minor']];
        // A new run has no lines yet, so there's nothing to look up first.
        $fresh
            ? PayRunLine::query()->create(['run_id' => $run->id, 'employee_id' => $e->id, ...$values])
            : PayRunLine::query()->updateOrCreate(['run_id' => $run->id, 'employee_id' => $e->id], $values);
    }

    /**
     * What approved timesheets and leave say for the period (Sprint 38C, ADR-0107):
     * hourly people are paid their approved hours, with hours past their normal
     * week as overtime and paid leave at their normal day; salaried people lose a
     * day's pay for each day of unpaid leave. Typed-in hours win.
     *
     * @return array{hours: float|null, overtime_hours: float|null, unpaid_days: float|null, paid_leave: list<array{name: string, days: float}>, waiting_weeks: list<string>, waiting_leave_days: float, linked: bool}
     */
    private function fromTimeAndLeave(PayRun $run, Employee $e, ?string $userId): array
    {
        $from = $run->period_start->toDateString();
        $to = $run->period_end->toDateString();
        $leave = $this->leave->inPeriod($e->staff_record_id, $from, $to);
        $out = ['hours' => null, 'overtime_hours' => null, 'unpaid_days' => $leave['unpaid'] > 0 && $e->basis === 'salary' ? $leave['unpaid'] : null,
            'paid_leave' => $leave['paid'], 'waiting_weeks' => [], 'waiting_leave_days' => $leave['waiting'], 'linked' => $userId !== null];
        if ($e->basis === 'hourly' && $userId !== null) {
            $time = $this->time->forPay($userId, $run->company_id, $from, $to);
            $normal = $e->hours_per_week * 60;
            $minutes = $over = 0;
            foreach ($time['weeks'] as $m) {
                $minutes += min($m, $normal);
                $over += max(0, $m - $normal);
            }
            $leaveHours = array_sum(array_column($leave['paid'], 'days')) * $e->hours_per_week / 5;
            $out['hours'] = round($minutes / 60 + $leaveHours, 2);
            $out['overtime_hours'] = $over > 0 ? round($over / 60, 2) : null;
            $out['waiting_weeks'] = $time['waiting'];
        }

        return $out;
    }

    private function totals(PayRun $run): void
    {
        $t = ['gross_minor' => 0, 'paye_minor' => 0, 'uif_minor' => 0, 'sdl_minor' => 0, 'deductions_minor' => 0, 'employer_minor' => 0, 'net_minor' => 0];
        foreach (PayRunLine::query()->where('run_id', $run->id)->get() as $l) {
            $s = $l->payslip;
            $t['gross_minor'] += $s['gross_minor'];
            $t['paye_minor'] += $s['paye_minor'];
            $t['uif_minor'] += $s['uif_employee_minor'] + $s['uif_employer_minor'];
            $t['sdl_minor'] += $s['sdl_minor'];
            $t['deductions_minor'] += $s['deductions_minor'];
            $t['employer_minor'] += array_sum(array_column($s['employer'], 'amount_minor'));
            $t['net_minor'] += $s['net_minor'];
        }
        $run->update($t);
    }

    private static function assertDraft(PayRun $run): void
    {
        if ($run->status !== 'draft') {
            throw new ProblemException(409, 'run-final', 'Already finalised', 'This pay run is final. Put mistakes right on the next one.');
        }
    }

    /** Changing a run waiting for approval is refused; changing an approved one needs approving again. */
    private function assertChangeable(PayRun $run): void
    {
        self::assertDraft($run);
        if ($run->approval_status === 'waiting') {
            throw new ProblemException(409, 'awaiting-approval', 'Waiting for approval', 'Take back the approval request to change it.');
        }
        if ($run->approval_status !== null) {
            $run->update(['approval_status' => null, 'approval_request_id' => null, 'approval_decided_at' => null]);
        }
    }

    /** Ask for the run to be approved, using the group's approval rules (amount: take-home). */
    public function askApproval(PayRun $run): PayRun
    {
        $this->access->assert(Permissions::MANAGE, $run->company_id, 'Only people who manage payroll can ask for a pay run to be approved.');
        self::assertDraft($run);
        if ($run->approval_status === 'waiting' || $run->approval_status === 'approved') {
            return $run;
        }
        $lines = PayRunLine::query()->where('run_id', $run->id)->count();
        $id = $this->approvals->askFor($run->company_id, 'payroll', 'Pay run '.$run->label, $run->net_minor,
            $lines.' '.($lines === 1 ? 'person' : 'people').', paid '.$run->pay_date->format('j F Y').'. Cost to the company R '.number_format(self::summary($run)['cost_minor'] / 100, 2, '.', ' ').'.',
            null, $this->access->userId(), 'payroll', $run->id);
        $run->update(['approval_request_id' => $id, 'approval_status' => 'waiting', 'approval_decided_at' => null]);
        $this->audit->record('payroll.run.approval_asked', 'pay_run', $run->id, $run->company_id, ['after' => ['label' => $run->label]]);

        return $run->refresh();
    }

    public function withdrawApproval(PayRun $run): PayRun
    {
        $this->access->assert(Permissions::MANAGE, $run->company_id, 'Only people who manage payroll can change pay runs.');
        self::assertDraft($run);
        if ($run->approval_status === 'waiting' && $run->approval_request_id !== null) {
            $this->approvals->withdraw($run->approval_request_id);
            $run->update(['approval_status' => null, 'approval_request_id' => null]);
            $this->audit->record('payroll.run.approval_withdrawn', 'pay_run', $run->id, $run->company_id, ['after' => ['label' => $run->label]]);
        }

        return $run->refresh();
    }

    /** The approval came back (ApprovalDecided, source "payroll"). */
    public function decided(ApprovalDecided $e): void
    {
        if ($e->sourceModule !== 'payroll' || $e->sourceId === null) {
            return;
        }
        $companies = $this->tenancy->run(new TenantContext($e->groupId), fn (): array => $this->organisations->companyIds());
        $this->tenancy->run(new TenantContext($e->groupId, $companies), function () use ($e): void {
            $run = PayRun::query()->find($e->sourceId);
            if (! $run instanceof PayRun || $run->approval_request_id !== $e->requestId || $run->approval_status !== 'waiting') {
                return;
            }
            $status = match ($e->status) {
                'approved' => 'approved',
                'cancelled' => null,
                default => 'declined',
            };
            $run->forceFill(['approval_status' => $status, 'approval_decided_at' => Carbon::now(), 'approval_request_id' => $status === null ? null : $run->approval_request_id])->save();
            $this->audit->record('payroll.run.approval_'.($status ?? 'cancelled'), 'pay_run', $run->id, $run->company_id, ['after' => ['label' => $run->label]]);
        });
    }
}
