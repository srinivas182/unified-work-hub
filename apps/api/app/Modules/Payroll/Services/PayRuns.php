<?php

declare(strict_types=1);

namespace App\Modules\Payroll\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Contracts\People;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Payroll\Events\PayRunFinalised;
use App\Modules\Payroll\Models\Employee;
use App\Modules\Payroll\Models\PayRun;
use App\Modules\Payroll\Models\PayRunLine;
use App\Modules\Payroll\Models\PaySettings;
use App\Modules\Payroll\Notifications\PayslipReady;
use App\Modules\Payroll\Permissions;
use App\Modules\Payroll\Services\Tax\PayCalculator;
use App\Modules\Staff\Contracts\StaffDirectory;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContextManager;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Pay runs (Sprint 37C, ADR-0104): everyone paid on a frequency for one
 * period, worked out with the pay calculator, changed while a draft (hours,
 * overtime, once-off amounts), then finalised: numbered, locked, posted to
 * the books and each person's payslip ready on the web and phone.
 *
 * @phpstan-import-type Payslip from PayCalculator
 *
 * @phpstan-type Inputs array{hours?: int|null, overtime_hours?: float, double_hours?: float, extras?: list<array{item_id: string, amount_minor: int}>}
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
        $people = Employee::query()->where('company_id', $companyId)->where('status', 'active')->where('frequency', $frequency)->orderBy('employee_number')->get();
        if ($people->isEmpty()) {
            throw new ProblemException(422, 'nobody', 'Nobody to pay', 'Nobody is paid '.($frequency === 'monthly' ? 'monthly' : ($frequency === 'weekly' ? 'weekly' : 'every two weeks')).'. Check their pay details under People.');
        }

        return DB::transaction(function () use ($companyId, $frequency, $payDate, $start, $end, $label, $people): PayRun {
            $run = PayRun::query()->create(['company_id' => $companyId, 'frequency' => $frequency, 'period_start' => $start, 'period_end' => $end, 'pay_date' => $payDate,
                'label' => $label, 'status' => 'draft', 'created_by' => $this->access->userId()]);
            foreach ($people as $e) {
                $this->writeLine($run, $e, []);
            }
            $this->totals($run);
            $this->audit->record('payroll.run.created', 'pay_run', $run->id, $companyId, ['after' => ['label' => $label, 'people' => $people->count()]]);

            return $run;
        });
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
            if ($e !== null && $e->tax_number === null) {
                $issues[] = ['line_id' => $l->id, 'name' => $l->name, 'blocking' => false, 'message' => 'No tax number yet: SARS needs it on their IRP5.'];
            }
        }

        return [...self::summary($run), 'lines' => array_values($lines->map(static fn (PayRunLine $l): array => ['id' => $l->id, 'employee_id' => $l->employee_id,
            'employee_number' => $l->employee_number, 'name' => $l->name, 'inputs' => $l->inputs, 'payslip' => $l->payslip, 'gross_minor' => $l->gross_minor, 'net_minor' => $l->net_minor,
            'previous_net_minor' => $previous[$l->employee_id] ?? null])->all()),
            'issues' => $issues];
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
        self::assertDraft($run);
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
        self::assertDraft($run);
        DB::transaction(function () use ($run): void {
            $existing = PayRunLine::query()->where('run_id', $run->id)->get()->keyBy('employee_id');
            foreach (Employee::query()->where('company_id', $run->company_id)->where('status', 'active')->where('frequency', $run->frequency)->get() as $e) {
                $this->writeLine($run, $e, $existing[$e->id]->inputs ?? []);
            }
            $this->totals($run);
        });

        return $run->refresh();
    }

    public function remove(PayRun $run): void
    {
        $this->access->assert(Permissions::MANAGE, $run->company_id, 'Only people who manage payroll can change pay runs.');
        self::assertDraft($run);
        $this->audit->record('payroll.run.removed', 'pay_run', $run->id, $run->company_id, ['before' => ['label' => $run->label]]);
        $run->delete();
    }

    /** Lock the run: numbered, payslips final, posted to the books. */
    public function finalise(PayRun $run): PayRun
    {
        $this->access->assert(Permissions::MANAGE, $run->company_id, 'Only people who manage payroll can finalise pay runs.');
        self::assertDraft($run);
        $lines = PayRunLine::query()->where('run_id', $run->id)->get();
        if ($lines->contains(fn (PayRunLine $l): bool => $l->net_minor < 0)) {
            throw new ProblemException(422, 'negative-pay', 'Someone’s pay is below nil', 'Lower a deduction for the people marked before finalising.');
        }
        DB::transaction(function () use ($run, $lines): void {
            PaySettings::query()->where('company_id', $run->company_id)->lockForUpdate()->first(); // one finaliser at a time per company
            $number = (int) PayRun::query()->where('company_id', $run->company_id)->max('number') + 1;
            $run->update(['status' => 'finalised', 'number' => $number, 'finalised_by' => $this->access->userId(), 'finalised_at' => Carbon::now()]);
            $this->audit->record('payroll.run.finalised', 'pay_run', $run->id, $run->company_id, ['after' => ['label' => $run->label, 'number' => $number, 'people' => $lines->count()]]);
            $uifEe = (int) $lines->sum(fn (PayRunLine $l): int => (int) $l->payslip['uif_employee_minor']);
            $uifEr = (int) $lines->sum(fn (PayRunLine $l): int => (int) $l->payslip['uif_employer_minor']);
            $group = (string) $this->tenancy->current()?->groupId;
            DB::afterCommit(fn () => $this->tellPeople($run, array_values($lines->map(fn (PayRunLine $l): string => $l->employee_id)->all())));
            DB::afterCommit(fn () => PayRunFinalised::dispatch($group, $run->company_id, $run->id, $run->label, $run->pay_date->toDateString(), $run->gross_minor, $run->paye_minor,
                $uifEe, $uifEr, $run->sdl_minor, $run->deductions_minor, $run->employer_minor, $run->net_minor));
        });

        return $run->refresh();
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
            'people' => $r->lines_count ?? PayRunLine::query()->where('run_id', $r->id)->count()];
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

    /** @param  list<string>  $employeeIds */
    private function tellPeople(PayRun $run, array $employeeIds): void
    {
        $records = Employee::query()->whereIn('id', $employeeIds)->pluck('staff_record_id')->all();
        $users = array_values(array_filter(array_map(fn (string $id): ?string => $this->staff->find($id)?->userId, $records)));
        if ($users === []) {
            return;
        }
        $host = $this->organisations->companyHost($run->company_id) ?? $this->organisations->currentGroup()->primaryHost ?? '';
        $port = config('uwh.web.port');
        $url = (string) config('uwh.web.scheme', 'https').'://'.$host.(is_numeric($port) ? ':'.$port : '').'/my-payslips';
        $this->people->notify($users, (new PayslipReady($run->label, $run->pay_date->format('j F Y'), $url))->withBrand($this->organisations->mailBrand($run->company_id)));
    }

    /** @param  Inputs  $inputs */
    private function writeLine(PayRun $run, Employee $e, array $inputs): void
    {
        $slip = $this->calculator->calculate($e, $run->pay_date->toDateString(), $inputs['extras'] ?? [], array_filter([
            'hours' => $inputs['hours'] ?? null, 'overtime_hours' => (float) ($inputs['overtime_hours'] ?? 0), 'double_hours' => (float) ($inputs['double_hours'] ?? 0),
        ], static fn ($v): bool => $v !== null));
        PayRunLine::query()->updateOrCreate(['run_id' => $run->id, 'employee_id' => $e->id], ['company_id' => $run->company_id, 'employee_number' => $e->employee_number,
            'name' => $this->staff->find($e->staff_record_id)->name ?? $e->employee_number, 'inputs' => $inputs, 'payslip' => $slip,
            'gross_minor' => $slip['gross_minor'], 'net_minor' => $slip['net_minor']]);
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
}
