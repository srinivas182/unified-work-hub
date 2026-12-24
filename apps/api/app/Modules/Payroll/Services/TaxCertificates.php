<?php

declare(strict_types=1);

namespace App\Modules\Payroll\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Payroll\Models\Employee;
use App\Modules\Payroll\Models\PayRun;
use App\Modules\Payroll\Models\PayRunLine;
use App\Modules\Payroll\Models\PaySettings;
use App\Modules\Payroll\Models\PaySubmission;
use App\Modules\Payroll\Permissions;
use App\Modules\Payroll\Services\Tax\PayCalculator;
use App\Modules\Staff\Contracts\StaffDirectory;
use App\Modules\Staff\Contracts\StaffRef;
use App\Support\Http\ProblemException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The EMP501 reconciliation and IRP5/IT3(a) tax certificates (Sprint 38B,
 * ADR-0106). Everything comes from final pay runs in the period:
 *
 * - interim: 1 March to 31 August (reconciliation period CCYY08);
 * - annual: the whole tax year, 1 March to the end of February (CCYY02).
 *
 * The import file follows SARS's PAYE Employer Reconciliation BRS (v25):
 * code,value pairs; text in double quotes; one record per line ending in
 * 9999; rand amounts without cents except the tax, UIF and SDL codes.
 */
final readonly class TaxCertificates
{
    public const SOFTWARE = 'Unified Work Hub';

    public function __construct(
        private PayrollAccess $access,
        private PayrollSetup $setup,
        private StaffDirectory $staff,
        private Organisations $organisations,
        private AuditTrail $audit,
    ) {}

    /**
     * The reconciliation for a tax year: each certificate, what's missing, and the totals against the EMP201s declared.
     *
     * @return array<string, mixed>
     */
    public function reconciliation(string $companyId, int $year, string $kind): array
    {
        $this->access->assert(Permissions::MANAGE, $companyId, 'Only people who manage payroll can see the EMP501.');
        [$from, $to, $period] = self::period($year, $kind);
        $settings = $this->setup->settings($companyId);
        $certs = $this->certificates($companyId, $year, $from, $to, $kind);
        $declared = PaySubmission::query()->where('company_id', $companyId)->where('kind', 'emp201')
            ->where('period', '>=', substr($from, 0, 7))->where('period', '<=', substr($to, 0, 7))->get();
        $totals = ['paye_minor' => 0, 'uif_minor' => 0, 'sdl_minor' => 0];
        foreach ($certs as $c) {
            $totals['paye_minor'] += $c['paye_minor'];
            $totals['uif_minor'] += $c['uif_minor'];
            $totals['sdl_minor'] += $c['sdl_minor'];
        }
        $total = array_sum($totals);
        $declaredTotal = (int) $declared->sum('total_minor');

        return [
            'year' => $year, 'kind' => $kind, 'period' => $period, 'from' => $from, 'to' => $to,
            'label' => ($kind === 'interim' ? 'Interim, ' : 'Annual, ').CarbonImmutable::parse($from)->format('j M Y').' to '.CarbonImmutable::parse($to)->format('j M Y'),
            'due' => $kind === 'interim' ? ($year - 1).'-10-31' : $year.'-05-31',
            'employer_problems' => self::employerProblems($settings),
            'certificates' => array_map(static fn (array $c): array => array_diff_key($c, ['codes' => 1, 'employee' => 1]), $certs),
            'totals' => [...$totals, 'total_minor' => $total],
            'declared' => ['months' => $declared->count(), 'total_minor' => $declaredTotal, 'difference_minor' => $total - $declaredTotal],
            'ready' => self::employerProblems($settings) === [] && ! collect($certs)->contains(fn (array $c): bool => $c['problems'] !== []) && $certs !== [],
        ];
    }

    /** @return array{0: string, 1: string} the import file for e@syFile and its name */
    public function file(string $companyId, int $year, string $kind, bool $test): array
    {
        $r = $this->reconciliation($companyId, $year, $kind);
        if (! $r['ready']) {
            throw new ProblemException(422, 'not-ready', 'Some details are missing', 'Fill in what’s listed first. SARS refuses a file with them missing.');
        }
        $settings = $this->setup->settings($companyId);
        [$from, $to, $period] = self::period($year, $kind);
        $certs = $this->certificates($companyId, $year, $from, $to, $kind);
        [$first, $last] = self::split((string) $settings->contact_name);
        $header = [
            2010 => self::text($this->organisations->mailBrand($companyId)->name, 90), 2015 => $test ? '"TEST"' : '"LIVE"', 2020 => $settings->paye_reference,
            2022 => $settings->sdl_reference !== null ? '"'.$settings->sdl_reference.'"' : null, 2024 => $settings->uif_reference !== null ? '"'.$settings->uif_reference.'"' : null,
            2025 => self::text($first, 50), 2036 => self::text($last, 50), 2026 => self::text(self::digits((string) $settings->contact_phone), 15),
            2027 => $settings->contact_email !== null ? self::text($settings->contact_email, 70) : null, 2028 => self::text(self::SOFTWARE, 70), 2029 => self::text(self::SOFTWARE.' Payroll', 70),
            2030 => (string) $year, 2031 => $period, 2082 => self::text((string) $settings->sic7, 5), 2037 => '"N"', 2064 => self::text((string) $settings->street, 26),
            2065 => self::text((string) $settings->suburb, 33), 2066 => self::text((string) $settings->city, 21), 2080 => self::text((string) $settings->postal_code, 4), 2081 => '"ZA"',
        ];
        $lines = [self::record($header)];
        foreach ($certs as $c) {
            $lines[] = self::record($c['codes']);
        }
        $lines[] = self::record([6010 => (string) (count($lines))]);
        $this->audit->record('payroll.emp501.file', 'company', $companyId, $companyId, ['after' => ['period' => $period, 'certificates' => count($certs), 'test' => $test]]);

        return [implode("\r\n", $lines)."\r\n", 'EMP501 '.$period.($test ? ' TEST' : '').'.csv'];
    }

    /**
     * One person's certificate for a tax year, for the PDF (their own, or anyone's for payroll managers).
     *
     * @return array<string, mixed>|null
     */
    public function forEmployee(Employee $e, int $year): ?array
    {
        $own = $this->staff->find($e->staff_record_id)?->userId === $this->access->userId();
        if (! $own && ! $this->access->can(Permissions::MANAGE, $e->company_id)) {
            throw new ProblemException(404, 'not-found', 'Not found', 'That tax certificate isn’t here.');
        }
        [$from, $to] = self::period($year, 'annual');
        $c = collect($this->certificates($e->company_id, $year, $from, $to, 'annual'))->firstWhere('employee_id', $e->id);

        return $c === null ? null : [...$c, 'employer' => $this->organisations->mailBrand($e->company_id)->name, 'paye_reference' => $this->setup->settings($e->company_id)->paye_reference,
            'complete' => CarbonImmutable::now()->toDateString() > $to];
    }

    /**
     * Tax years with final pay for each of the signed-in person's payroll records.
     *
     * @return list<array{employee_id: string, company: string, year: int, label: string, complete: bool}>
     */
    public function mine(): array
    {
        $out = [];
        $names = $this->organisations->companyNames();
        foreach (array_keys($names) as $companyId) {
            $ref = $this->staff->forUser($this->access->userId(), $companyId);
            $e = $ref !== null ? Employee::query()->where('staff_record_id', $ref->id)->first() : null;
            if ($e === null) {
                continue;
            }
            $runIds = PayRunLine::query()->where('employee_id', $e->id)->pluck('run_id');
            $dates = PayRun::query()->whereIn('id', $runIds)->where('status', 'finalised')->pluck('pay_date');
            $years = $dates->map(fn ($d): int => self::taxYear(CarbonImmutable::parse((string) $d)))->unique()->sortDesc();
            foreach ($years as $y) {
                $complete = CarbonImmutable::now()->toDateString() > $y.'-02-28';
                $out[] = ['employee_id' => $e->id, 'company' => $names[$companyId] ?? '', 'year' => (int) $y,
                    'label' => 'Tax year March '.($y - 1).' to February '.$y.($complete ? '' : ' (so far)'), 'complete' => $complete];
            }
        }

        return $out;
    }

    /** The tax year a date falls in: the year in which it ends, in February. */
    public static function taxYear(CarbonImmutable $d): int
    {
        return $d->month >= 3 ? $d->year + 1 : $d->year;
    }

    /** @return array{0: string, 1: string, 2: string} from, to and the reconciliation period CCYYMM */
    public static function period(int $year, string $kind): array
    {
        $from = ($year - 1).'-03-01';
        $to = $kind === 'interim' ? ($year - 1).'-08-31' : CarbonImmutable::parse($year.'-03-01')->subDay()->toDateString();

        return [$from, $to, $kind === 'interim' ? ($year - 1).'08' : $year.'02'];
    }

    /** @return list<string> */
    public static function employerProblems(PaySettings $s): array
    {
        return array_values(array_filter([
            $s->paye_reference === null ? 'PAYE reference number' : null,
            $s->contact_name === null || ! str_contains(trim($s->contact_name), ' ') ? 'contact person’s first name and surname' : null,
            $s->contact_phone === null ? 'contact phone number' : null,
            $s->sic7 === null ? 'SIC7 code (what the company does, 5 digits)' : null,
            $s->street === null || $s->postal_code === null || ($s->suburb === null && $s->city === null) ? 'business address (street, suburb or city, postal code)' : null,
        ]));
    }

    /**
     * Each person's certificate in the period, with the SARS codes.
     *
     * @return list<array{employee_id: string, employee_number: string, name: string, type: string, certificate: string, gross_minor: int, paye_minor: int, uif_minor: int, sdl_minor: int, periods: int, problems: list<string>, income: array<int, int>, deductions: array<int, int>, codes: array<int, string|null>, employee: Employee}>
     */
    private function certificates(string $companyId, int $year, string $from, string $to, string $kind): array
    {
        $settings = $this->setup->settings($companyId);
        $runs = PayRun::query()->where('company_id', $companyId)->where('status', 'finalised')->whereDate('pay_date', '>=', $from)->whereDate('pay_date', '<=', $to)->get()->keyBy('id');
        /** @var Collection<string, Collection<int, PayRunLine>> $byPerson */
        $byPerson = PayRunLine::query()->whereIn('run_id', $runs->keys())->get()->groupBy('employee_id');
        $people = Employee::query()->whereIn('id', $byPerson->keys())->get()->keyBy('id');
        $out = [];
        foreach ($byPerson as $employeeId => $lines) {
            $e = $people[$employeeId] ?? null;
            if ($e === null) {
                continue;
            }
            $ref = $this->staff->find($e->staff_record_id);
            $income = [];
            $deductions = [];
            $paye = $uif = $sdl = $credit = 0;
            foreach ($lines as $l) {
                $s = $l->payslip;
                foreach ($s['earnings'] as $x) {
                    $code = $x['sars_code'] ?? '3713';
                    $income[(int) $code] = ($income[(int) $code] ?? 0) + (int) $x['amount_minor'];
                }
                foreach ($s['employer'] as $x) {
                    $code = (string) ($x['sars_code'] ?? '');
                    if ($code === '3817' || $code === '3810') { // taxable benefits; the employee is deemed to have paid them in
                        $income[(int) $code] = ($income[(int) $code] ?? 0) + (int) $x['amount_minor'];
                        $deemed = $code === '3817' ? 4001 : 4005;
                        $deductions[$deemed] = ($deductions[$deemed] ?? 0) + (int) $x['amount_minor'];
                        $employer = $code === '3817' ? 4472 : 4474;
                        $deductions[$employer] = ($deductions[$employer] ?? 0) + (int) $x['amount_minor'];
                    }
                }
                foreach ($s['deductions'] as $x) {
                    $code = (string) ($x['sars_code'] ?? '');
                    if ($code !== '') {
                        $deductions[(int) $code] = ($deductions[(int) $code] ?? 0) + (int) $x['amount_minor'];
                    }
                }
                $paye += (int) $s['paye_minor'];
                $uif += (int) $s['uif_employee_minor'] + (int) $s['uif_employer_minor'];
                $sdl += (int) $s['sdl_minor'];
                $credit += (int) $s['medical_credit_minor'];
            }
            ksort($income);
            ksort($deductions);
            $type = $paye > 0 ? 'IRP5' : 'IT3(a)';
            $problems = self::personProblems($e, $ref, $type);
            $certificate = self::certificateNumber((string) $settings->paye_reference, $year, $kind, $e->employee_number);
            $out[] = [
                'employee_id' => $e->id, 'employee_number' => $e->employee_number, 'name' => $ref->name ?? $e->employee_number, 'type' => $type, 'certificate' => $certificate,
                'gross_minor' => array_sum($income), 'paye_minor' => $paye, 'uif_minor' => $uif, 'sdl_minor' => $sdl, 'periods' => $lines->count(), 'problems' => $problems,
                'income' => $income, 'deductions' => $deductions, 'employee' => $e,
                'codes' => $this->codes($e, $ref, $settings, $year, $type, $certificate, $income, $deductions, $paye, $uif, $sdl, $credit, $from, $to, $lines->count()),
            ];
        }
        usort($out, static fn (array $a, array $b): int => strcmp($a['employee_number'], $b['employee_number']));

        return $out;
    }

    /**
     * @param  array<int, int>  $income
     * @param  array<int, int>  $deductions
     * @return array<int, string|null>
     */
    private function codes(Employee $e, ?StaffRef $ref, PaySettings $s, int $year, string $type, string $certificate, array $income, array $deductions, int $paye, int $uif, int $sdl,
        int $credit, string $from, string $to, int $periods): array
    {
        [$first, $surname] = self::split($ref->name ?? '');
        $names = array_slice(explode(' ', $first), 0, 2);
        $initials = implode('', array_map(static fn (string $n): string => mb_strtoupper(mb_substr($n, 0, 1)), explode(' ', $first)));
        $start = max($from, $ref->startDate ?? $from);
        $end = min($to, $ref->endDate ?? $to);
        $perYear = PayCalculator::PERIODS[$e->frequency] ?? 12;
        $c = [
            3010 => '"'.$certificate.'"', 3015 => '"'.$type.'"', 3020 => $e->id_number !== null ? '"A"' : '"B"', 3025 => (string) $year,
            3030 => self::text($surname, 120), 3040 => self::text(implode(' ', $names), 90), 3050 => self::text(mb_substr($initials, 0, 5), 5),
            3060 => $e->id_number, 3080 => $e->date_of_birth?->format('Ymd'), 3100 => $e->tax_number,
            3136 => self::text(self::digits((string) $s->contact_phone), 15),
            3147 => self::text((string) $s->street, 26), 3148 => $s->suburb !== null ? self::text($s->suburb, 33) : null, 3149 => $s->city !== null ? self::text($s->city, 21) : null,
            3150 => self::text((string) $s->postal_code, 4), 3151 => '"ZA"',
            3160 => self::text($e->employee_number, 25), 3170 => str_replace('-', '', $start), 3180 => str_replace('-', '', $end),
            3195 => $type === 'IRP5' ? '"N"' : null, 3200 => number_format($perYear, 4, '.', ''), 3210 => number_format($periods, 4, '.', ''),
            3214 => self::text((string) $e->home_street, 26), 3215 => $e->home_suburb !== null ? self::text($e->home_suburb, 33) : null,
            3216 => $e->home_city !== null ? self::text($e->home_city, 21) : null, 3217 => self::text((string) $e->home_postal_code, 4), 3285 => '"ZA"',
        ];
        if ($e->bank_account !== null && $e->bank_branch !== null) {
            $c += [3240 => (string) (['cheque' => 1, 'savings' => 2, 'transmission' => 3][(string) $e->bank_account_type] ?? 1), 3241 => self::text($e->bank_account, 16),
                3242 => $e->bank_branch, 3245 => self::text(mb_substr($ref->name ?? '', 0, 49), 49), 3246 => '1'];
        } else {
            $c[3240] = '0';
        }
        $gross = 0;
        foreach ($income as $code => $minor) {
            $rand = intdiv($minor, 100);
            if ($rand > 0) {
                $c[$code] = (string) $rand;
                $gross += $rand;
            }
        }
        $c[3699] = (string) $gross;
        foreach ($deductions as $code => $minor) {
            $rand = intdiv($minor, 100);
            if ($rand > 0) {
                $c[$code] = (string) $rand;
            }
        }
        $money = static fn (int $m): string => number_format($m / 100, 2, '.', '');
        if ($type === 'IRP5') {
            $c[4102] = $money($paye);
            if (isset($c[4005])) {
                $c[4116] = $money($credit);
            }
        }
        if ($s->uif_reference !== null) {
            $c[4141] = $money($uif);
        }
        if ($s->sdl_reference !== null) {
            $c[4142] = $money($sdl);
        }
        $c[4149] = $money(($type === 'IRP5' ? $paye : 0) + ($s->uif_reference !== null ? $uif : 0) + ($s->sdl_reference !== null ? $sdl : 0));
        if ($type === 'IT3(a)') {
            $c[4150] = '"01"'; // earning less than the tax threshold
        }

        return $c;
    }

    /** @return list<string> */
    private static function personProblems(Employee $e, ?StaffRef $ref, string $type): array
    {
        return array_values(array_filter([
            $ref === null || ! str_contains(trim($ref->name), ' ') ? 'first name and surname' : null,
            $e->id_number === null && $e->date_of_birth === null ? 'ID number or date of birth' : null,
            $type === 'IRP5' && $e->tax_number === null ? 'income tax number (PAYE was deducted)' : null,
            $e->home_street === null || $e->home_postal_code === null ? 'home address (street and postal code)' : null,
        ]));
    }

    /** 30 capitals and digits: the PAYE number, the tax year, 08 or 02, then the employee number padded. */
    public static function certificateNumber(string $paye, int $year, string $kind, string $employeeNumber): string
    {
        $tail = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $employeeNumber));

        return str_pad($paye, 10, '0').$year.($kind === 'interim' ? '08' : '02').str_pad(substr($tail, -14), 14, '0', STR_PAD_LEFT);
    }

    /** @param  array<int, string|null>  $codes */
    private static function record(array $codes): string
    {
        $parts = [];
        foreach ($codes as $code => $value) {
            if ($value !== null && $value !== '' && $value !== '""') {
                $parts[] = $code.','.$value;
            }
        }
        $parts[] = '9999';

        return implode(',', $parts);
    }

    /** A text field: quoted, no commas, pipes or quotes, no leading space, cut to its length. */
    private static function text(string $v, int $max): string
    {
        $clean = trim((string) preg_replace('/[,|"\r\n]+/', ' ', $v));

        return '"'.mb_substr($clean, 0, $max).'"';
    }

    private static function digits(string $v): string
    {
        return (string) preg_replace('/\D/', '', $v);
    }

    /**
     * "Thabo Sipho Nkosi" → ["Thabo Sipho", "Nkosi"].
     *
     * @return array{0: string, 1: string}
     */
    private static function split(string $name): array
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $last = (string) array_pop($parts);

        return [implode(' ', $parts), $last];
    }
}
