<?php

declare(strict_types=1);

namespace App\Modules\Payroll\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Payroll\Models\PayRun;
use App\Modules\Payroll\Models\PaySubmission;
use App\Modules\Payroll\Permissions;
use App\Support\Http\ProblemException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * The monthly EMP201 (Sprint 38A, ADR-0105): PAYE, SDL and UIF from every
 * final pay run paid in the month, ready to type into eFiling, with the due
 * date. Once submitted, the person records SARS's 19-digit payment reference
 * (PRN); a run finalised afterwards for that month shows the difference.
 */
final readonly class Emp201
{
    public function __construct(private PayrollAccess $access, private PayrollSetup $setup, private AuditTrail $audit) {}

    /**
     * The last twelve months that have final pay runs, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function months(string $companyId): array
    {
        $this->access->assert(Permissions::MANAGE, $companyId, 'Only people who manage payroll can see SARS declarations.');
        $runs = PayRun::query()->where('company_id', $companyId)->where('status', 'finalised')
            ->whereDate('pay_date', '>=', CarbonImmutable::now()->subMonths(12)->startOfMonth()->toDateString())->get();
        $byMonth = $runs->groupBy(fn (PayRun $r): string => $r->pay_date->format('Y-m'));
        $submitted = PaySubmission::query()->where('company_id', $companyId)->where('kind', 'emp201')->get()->keyBy('period');
        $settings = $this->setup->settings($companyId);
        $out = [];
        foreach ($byMonth->sortKeysDesc() as $period => $list) {
            $paye = (int) $list->sum('paye_minor');
            $sdl = (int) $list->sum('sdl_minor');
            $uif = (int) $list->sum('uif_minor');
            $s = $submitted[$period] ?? null;
            $out[] = [
                'period' => $period,
                'label' => CarbonImmutable::parse($period.'-01')->format('F Y'),
                'due_on' => self::dueOn((string) $period),
                'runs' => array_values($list->sortBy('pay_date')->map(fn (PayRun $r): array => ['id' => $r->id, 'label' => $r->label, 'pay_date' => $r->pay_date->toDateString()])->all()),
                'paye_minor' => $paye, 'sdl_minor' => $sdl, 'uif_minor' => $uif, 'eti_minor' => 0, 'total_minor' => $paye + $sdl + $uif,
                'references' => ['paye' => $settings->paye_reference, 'sdl' => $settings->sdl_reference, 'uif' => $settings->uif_reference],
                'submitted' => $s === null ? null : ['prn' => $s->prn, 'at' => $s->submitted_at?->toIso8601String(), 'total_minor' => $s->total_minor,
                    'difference_minor' => ($paye + $sdl + $uif) - $s->total_minor],
            ];
        }

        return $out;
    }

    /** Record that the EMP201 for a month was submitted on eFiling, with SARS's payment reference. */
    public function markSubmitted(string $companyId, string $period, string $prn): PaySubmission
    {
        $this->access->assert(Permissions::MANAGE, $companyId, 'Only people who manage payroll can record SARS declarations.');
        $month = collect($this->months($companyId))->firstWhere('period', $period)
            ?? throw new ProblemException(422, 'no-runs', 'Nothing to declare', 'There are no final pay runs paid in that month.');
        if (! self::validPrn($prn, (string) $this->setup->settings($companyId)->paye_reference)) {
            throw ValidationException::withMessages(['prn' => 'That isn’t a payment reference. It’s the 19 characters at the top of the EMP201, starting with your PAYE number.']);
        }
        $s = PaySubmission::query()->updateOrCreate(['company_id' => $companyId, 'kind' => 'emp201', 'period' => $period], [
            'paye_minor' => $month['paye_minor'], 'sdl_minor' => $month['sdl_minor'], 'uif_minor' => $month['uif_minor'], 'total_minor' => $month['total_minor'],
            'prn' => strtoupper($prn), 'submitted_by' => $this->access->userId(), 'submitted_at' => Carbon::now(),
        ]);
        $this->audit->record('payroll.emp201.submitted', 'pay_submission', $s->id, $companyId, ['after' => ['period' => $period, 'total_minor' => $month['total_minor']]]);

        return $s;
    }

    /**
     * SARS's payment reference is 19 characters and starts with the PAYE
     * reference (10 digits starting with 7). We check that much, and that it
     * starts with the company's own PAYE number when we know it.
     */
    public static function validPrn(string $prn, string $payeReference): bool
    {
        $prn = strtoupper(trim($prn));
        if (preg_match('/^7\d{9}[A-Z0-9]{9}$/', $prn) !== 1) {
            return false;
        }

        return $payeReference === '' || str_starts_with($prn, $payeReference);
    }

    /** The 7th of the next month, or the working day before when it's a weekend or public holiday. */
    public static function dueOn(string $period): string
    {
        $d = CarbonImmutable::parse($period.'-01')->addMonth()->setDay(7);
        while ($d->isWeekend() || in_array($d->format('m-d'), ['01-01', '03-21', '04-27', '05-01', '06-16', '08-09', '09-24', '12-16', '12-25', '12-26'], true)) {
            $d = $d->subDay();
        }

        return $d->toDateString();
    }
}
