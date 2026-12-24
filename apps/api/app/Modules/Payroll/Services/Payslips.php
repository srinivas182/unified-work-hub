<?php

declare(strict_types=1);

namespace App\Modules\Payroll\Services;

use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Payroll\Models\Employee;
use App\Modules\Payroll\Models\PayRun;
use App\Modules\Payroll\Models\PayRunLine;
use App\Modules\Payroll\Permissions;
use App\Modules\Staff\Contracts\StaffDirectory;
use App\Support\Http\ProblemException;

/**
 * Payslips (Sprint 37C): each person sees their own from finalised pay runs,
 * on the web and phone; people who manage payroll see everyone's.
 */
final readonly class Payslips
{
    public function __construct(
        private PayrollAccess $access,
        private PayrollSetup $setup,
        private StaffDirectory $staff,
        private Organisations $organisations,
        private PayslipPdf $pdf,
    ) {}

    /**
     * The signed-in person's payslips, newest first.
     *
     * @return list<array{id: string, company: string, label: string, pay_date: string, gross_minor: int, net_minor: int, paye_minor: int}>
     */
    public function mine(): array
    {
        $userId = $this->access->userId();
        $names = $this->organisations->companyNames();
        $employees = [];
        foreach (array_keys($names) as $companyId) {
            $ref = $this->staff->forUser($userId, $companyId);
            if ($ref !== null) {
                $e = Employee::query()->where('staff_record_id', $ref->id)->first();
                if ($e !== null) {
                    $employees[$e->id] = $e;
                }
            }
        }
        if ($employees === []) {
            return [];
        }
        $lines = PayRunLine::query()->whereIn('employee_id', array_keys($employees))->get();
        $runs = PayRun::query()->whereIn('id', $lines->pluck('run_id'))->where('status', 'finalised')->get()->keyBy('id');

        return array_values($lines->filter(fn (PayRunLine $l): bool => isset($runs[$l->run_id]))
            ->sortByDesc(fn (PayRunLine $l): string => $runs[$l->run_id]->pay_date->toDateString())
            ->map(fn (PayRunLine $l): array => ['id' => $l->id, 'company' => $names[$l->company_id] ?? '', 'label' => $runs[$l->run_id]->label,
                'pay_date' => $runs[$l->run_id]->pay_date->toDateString(), 'gross_minor' => $l->gross_minor, 'net_minor' => $l->net_minor, 'paye_minor' => (int) $l->payslip['paye_minor']])->all());
    }

    /** @return array<string, mixed> one payslip, for its owner or someone who manages payroll */
    public function show(PayRunLine $line): array
    {
        [$run] = $this->authorise($line);

        return ['id' => $line->id, 'name' => $line->name, 'label' => $run->label, 'pay_date' => $run->pay_date->toDateString(), 'status' => $run->status, 'payslip' => $line->payslip];
    }

    /** @return array{0: string, 1: string} the PDF and its file name */
    public function pdf(PayRunLine $line): array
    {
        [$run, $e] = $this->authorise($line);
        $job = $this->staff->find($e->staff_record_id)->jobTitle ?? '';
        $bytes = $this->pdf->render($line, $run, $e, $job, $this->setup->settings($line->company_id), $this->organisations->mailBrand($line->company_id));

        return [$bytes, 'Payslip '.$run->label.' '.$e->employee_number.'.pdf'];
    }

    /** @return array{0: PayRun, 1: Employee} */
    private function authorise(PayRunLine $line): array
    {
        $run = PayRun::query()->findOrFail($line->run_id);
        $e = Employee::query()->findOrFail($line->employee_id);
        $own = $this->staff->find($e->staff_record_id)?->userId === $this->access->userId();
        if (! $this->access->can(Permissions::MANAGE, $line->company_id) && ! ($own && $run->status === 'finalised')) {
            throw new ProblemException(404, 'not-found', 'Not found', 'That payslip isn’t here.');
        }

        return [$run, $e];
    }
}
