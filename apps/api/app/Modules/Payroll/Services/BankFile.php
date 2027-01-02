<?php

declare(strict_types=1);

namespace App\Modules\Payroll\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Payroll\Models\Employee;
use App\Modules\Payroll\Models\PayRun;
use App\Modules\Payroll\Models\PayRunLine;
use App\Modules\Payroll\Permissions;
use App\Support\Http\ProblemException;

/**
 * The bank payments file for a final pay run (Sprint 38A, ADR-0105): one
 * row per person with their full account number, for importing into
 * business online banking as a bulk payment. It's the one place full
 * account numbers leave the platform, so it's for people who manage payroll
 * only, recorded in the audit log, and never cached.
 */
final readonly class BankFile
{
    public function __construct(private PayrollAccess $access, private Organisations $organisations, private AuditTrail $audit) {}

    /**
     * Who's in the file and who isn't, without account numbers.
     *
     * @return array{count: int, total_minor: int, missing: list<string>, reference: string}
     */
    public function summary(PayRun $run): array
    {
        [$rows, $missing] = $this->rows($run);

        return ['count' => count($rows), 'total_minor' => array_sum(array_column($rows, 'amount_minor')), 'missing' => $missing, 'reference' => $this->reference($run)];
    }

    /** @return array{0: string, 1: string} the CSV and its file name */
    public function csv(PayRun $run): array
    {
        [$rows, $missing] = $this->rows($run);
        if ($rows === []) {
            throw new ProblemException(422, 'no-bank-accounts', 'Nobody to pay by bank', 'Nobody in this run has a bank account on file. Add them under People.');
        }
        $reference = $this->reference($run);
        $lines = [['Name', 'Bank', 'Branch code', 'Account number', 'Account type', 'Amount', 'Their reference', 'Our reference']];
        foreach ($rows as $r) {
            $lines[] = [$r['name'], $r['bank'], $r['branch'], $r['account'], $r['type'], number_format($r['amount_minor'] / 100, 2, '.', ''), $reference, mb_substr('Salary '.$r['number'], 0, 20)];
        }
        $out = fopen('php://temp', 'r+');
        if ($out === false) {
            throw new ProblemException(500, 'file', 'Couldn’t make the file', 'Try again in a moment.');
        }
        foreach ($lines as $l) {
            fputcsv($out, array_map(self::safe(...), $l), ',', '"', '');
        }
        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);
        if ($run->bank_file_at === null) {
            $run->forceFill(['bank_file_at' => now()])->save(); // from now on the run can't be undone (ADR-0171)
        }
        $this->audit->record('payroll.bank_file.downloaded', 'pay_run', $run->id, $run->company_id, ['after' => ['label' => $run->label, 'people' => count($rows), 'left_out' => count($missing)]]);

        return [$csv, 'Bank payments '.$run->label.'.csv'];
    }

    /** @return array{0: list<array{name: string, number: string, bank: string, branch: string, account: string, type: string, amount_minor: int}>, 1: list<string>} */
    private function rows(PayRun $run): array
    {
        $this->access->assert(Permissions::MANAGE, $run->company_id, 'Only people who manage payroll can download bank payments.');
        if ($run->status !== 'finalised') {
            throw new ProblemException(409, 'run-draft', 'Finalise first', 'The bank file is ready once the pay run is final, so nobody is paid twice.');
        }
        $lines = PayRunLine::query()->where('run_id', $run->id)->orderBy('employee_number')->get();
        $people = Employee::query()->whereIn('id', $lines->pluck('employee_id'))->get()->keyBy('id');
        $rows = [];
        $missing = [];
        foreach ($lines as $l) {
            $e = $people[$l->employee_id] ?? null;
            if ($l->net_minor <= 0) {
                continue;
            }
            if ($e === null || $e->bank_account === null || $e->bank_branch === null) {
                $missing[] = $l->name;

                continue;
            }
            $rows[] = ['name' => $l->name, 'number' => $l->employee_number, 'bank' => Employees::BANKS[(string) $e->bank] ?? (string) $e->bank, 'branch' => $e->bank_branch,
                'account' => $e->bank_account, 'type' => ucfirst((string) ($e->bank_account_type ?? 'cheque')), 'amount_minor' => $l->net_minor];
        }

        return [$rows, $missing];
    }

    /** What staff see on their bank statement: the company and the period, 20 characters at most. */
    private function reference(PayRun $run): string
    {
        $name = preg_replace('/[^A-Za-z0-9 ]/', '', $this->organisations->mailBrand($run->company_id)->name) ?? '';

        return mb_substr(trim(mb_substr($name, 0, 12)).' '.$run->pay_date->format('M y'), 0, 20);
    }

    /** Spreadsheet programs run cells that start with = + - @ as formulas; a leading apostrophe stops that. */
    private static function safe(string $v): string
    {
        return preg_match('/^[=+\-@\t\r]/', $v) === 1 ? "'".$v : $v;
    }
}
