<?php

declare(strict_types=1);

namespace App\Modules\Payroll\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Payroll\Models\Employee;
use App\Modules\Payroll\Models\EmployeeItem;
use App\Modules\Payroll\Models\PayItem;
use App\Modules\Payroll\Models\PaySettings;
use App\Modules\Payroll\Permissions;
use App\Modules\Staff\Contracts\StaffDirectory;
use App\Modules\Staff\Contracts\StaffRef;
use App\Support\Http\ProblemException;
use Illuminate\Support\Facades\DB;

/**
 * People on the payroll and their pay (Sprint 37A, ADR-0102). Each comes from
 * a staff record. Tax and ID numbers and bank accounts are checked, kept
 * encrypted and only ever shown by their last four digits; the audit log
 * says which fields changed, never their values.
 */
final readonly class Employees
{
    public const BANKS = ['absa' => 'Absa', 'capitec' => 'Capitec', 'fnb' => 'FNB', 'nedbank' => 'Nedbank', 'standard_bank' => 'Standard Bank', 'discovery' => 'Discovery Bank',
        'investec' => 'Investec', 'tymebank' => 'TymeBank', 'african_bank' => 'African Bank', 'bidvest' => 'Bidvest Bank', 'other' => 'Another bank'];

    /** Universal branch codes for the big banks, filled in when the bank is chosen. */
    public const BRANCHES = ['absa' => '632005', 'capitec' => '470010', 'fnb' => '250655', 'nedbank' => '198765', 'standard_bank' => '051001', 'discovery' => '679000',
        'investec' => '580105', 'tymebank' => '678910', 'african_bank' => '430000', 'bidvest' => '462005'];

    /**
     * Whether a change would change where this person is paid: a new account
     * number, or a different bank, branch or account type (Sprint 54A-2).
     *
     * @param  array<string, mixed>  $data
     */
    public static function changesBank(Employee $e, array $data): bool
    {
        $account = isset($data['bank_account']) ? preg_replace('/\D/', '', (string) $data['bank_account']) : '';
        if ($account !== '' && $account !== $e->bank_account) {
            return true;
        }
        foreach (['bank', 'bank_branch', 'bank_account_type'] as $field) {
            if (isset($data[$field]) && (string) $data[$field] !== (string) $e->{$field} && $e->bank_account !== null) {
                return true;
            }
        }

        return false;
    }

    public function __construct(private PayrollAccess $access, private PayrollSetup $setup, private StaffDirectory $staff, private AuditTrail $audit) {}

    /**
     * Everyone on the payroll, and staff who aren't on it yet.
     *
     * @return array{employees: list<array<string, mixed>>, not_on_payroll: list<array{id: string, name: string, job_title: string}>}
     */
    public function list(string $companyId): array
    {
        $this->access->assert(Permissions::MANAGE, $companyId, 'Only people who manage payroll can see everyone’s pay.');
        $this->setup->settings($companyId);
        $staff = [];
        foreach ($this->staff->current($companyId) as $ref) {
            $staff[$ref->id] = $ref;
        }
        $employees = Employee::query()->where('company_id', $companyId)->orderBy('employee_number')->get();
        $on = $employees->pluck('staff_record_id')->all();

        return [
            'employees' => array_values($employees->map(fn (Employee $e): array => $this->present($e, $staff[$e->staff_record_id] ?? null))->all()),
            'not_on_payroll' => array_values(array_map(static fn ($s): array => ['id' => $s->id, 'name' => $s->name, 'job_title' => $s->jobTitle],
                array_filter($staff, static fn ($s): bool => ! in_array($s->id, $on, true)))),
        ];
    }

    /** @return array<string, mixed> one employee with their regular earnings and deductions */
    public function show(Employee $e): array
    {
        $this->access->assert(Permissions::MANAGE, $e->company_id, 'Only people who manage payroll can see everyone’s pay.');
        $items = EmployeeItem::query()->where('employee_id', $e->id)->get()->keyBy('item_id');
        $catalogue = PayItem::query()->where('company_id', $e->company_id)->whereIn('id', $items->keys())->get()->keyBy('id');

        return [...$this->present($e, $this->staff->find($e->staff_record_id)), 'items' => array_values($items->map(static fn (EmployeeItem $i): array => [
            'item_id' => $i->item_id, 'name' => $catalogue[$i->item_id]->name ?? '', 'kind' => $catalogue[$i->item_id]->kind ?? 'earning',
            'amount_minor' => $i->amount_minor, 'percent_bp' => $i->percent_bp,
        ])->all())];
    }

    /** @param  array<string, mixed>  $data */
    public function add(string $companyId, string $staffRecordId, array $data): Employee
    {
        $this->access->assert(Permissions::MANAGE, $companyId, 'Only people who manage payroll can add people to it.');
        $ref = $this->staff->find($staffRecordId);
        if ($ref === null || $ref->companyId !== $companyId) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Choose someone from this company’s staff.');
        }
        if (Employee::query()->where('staff_record_id', $staffRecordId)->exists()) {
            throw new ProblemException(409, 'already-on-payroll', 'Already on the payroll', $ref->name.' is already on the payroll.');
        }
        $this->setup->settings($companyId);
        $employee = DB::transaction(function () use ($companyId, $staffRecordId, $data): Employee {
            // The company's settings row is the lock, so two people adding at once get different numbers.
            PaySettings::query()->where('company_id', $companyId)->lockForUpdate()->first();
            $next = Employee::query()->where('company_id', $companyId)->count() + 1;

            return Employee::query()->create([...$this->clean($data, null), 'company_id' => $companyId, 'staff_record_id' => $staffRecordId,
                'employee_number' => sprintf('E%03d', $next), 'status' => 'active']);
        });
        $this->audit->record('payroll.employee.added', 'pay_employee', $employee->id, $companyId, ['after' => ['employee_number' => $employee->employee_number]]);

        return $employee;
    }

    /** @param  array<string, mixed>  $data */
    public function update(Employee $e, array $data): Employee
    {
        $this->access->assert(Permissions::MANAGE, $e->company_id, 'Only people who manage payroll can change pay details.');
        $clean = $this->clean($data, $e);
        $was = static fn (string $k): string => $k === 'date_of_birth' ? (string) $e->date_of_birth?->toDateString() : (string) json_encode($e->getAttribute($k));
        $now = static fn (string $k, mixed $v): string => $k === 'date_of_birth' ? (string) $v : (string) json_encode($v);
        $changed = array_keys(array_filter($clean, static fn (mixed $v, string $k): bool => $now($k, $v) !== $was($k), ARRAY_FILTER_USE_BOTH));
        $e->update($clean);
        if ($changed !== []) {
            $this->audit->record('payroll.employee.changed', 'pay_employee', $e->id, $e->company_id, ['after' => ['changed' => array_values(array_diff($changed, ['id_last4', 'bank_last4']))]]);
        }

        return $e;
    }

    /**
     * Replace the employee's regular earnings and deductions.
     *
     * @param  list<array{item_id: string, amount_minor: int|null, percent_bp: int|null}>  $rows
     */
    public function setItems(Employee $e, array $rows): void
    {
        $this->access->assert(Permissions::MANAGE, $e->company_id, 'Only people who manage payroll can change pay.');
        $catalogue = PayItem::query()->where('company_id', $e->company_id)->whereNull('archived_at')->get()->keyBy('id');
        $seen = [];
        foreach ($rows as $row) {
            $item = $catalogue[$row['item_id']] ?? throw new ProblemException(422, 'validation', 'Some details need fixing', 'Choose one of this company’s earnings or deductions.');
            if ($item->key === 'basic') {
                throw new ProblemException(422, 'validation', 'Some details need fixing', 'Basic salary comes from the pay details above.');
            }
            if (isset($seen[$item->id])) {
                throw new ProblemException(422, 'validation', 'Some details need fixing', $item->name.' is listed twice.');
            }
            $seen[$item->id] = true;
            $percent = $item->calc === 'percent';
            if ($percent ? ($row['percent_bp'] === null || $row['percent_bp'] <= 0 || $row['percent_bp'] > 10000) : ($row['amount_minor'] === null || $row['amount_minor'] <= 0)) {
                throw new ProblemException(422, 'validation', 'Some details need fixing', $percent ? 'Give '.$item->name.' as a percentage of basic, up to 100%.' : 'Give an amount for '.$item->name.'.');
            }
        }
        DB::transaction(function () use ($e, $rows, $catalogue): void {
            EmployeeItem::query()->where('employee_id', $e->id)->delete();
            foreach ($rows as $row) {
                $percent = $catalogue[$row['item_id']]->calc === 'percent';
                EmployeeItem::query()->create(['company_id' => $e->company_id, 'employee_id' => $e->id, 'item_id' => $row['item_id'],
                    'amount_minor' => $percent ? null : $row['amount_minor'], 'percent_bp' => $percent ? $row['percent_bp'] : null]);
            }
        });
        $this->audit->record('payroll.employee.items_changed', 'pay_employee', $e->id, $e->company_id, ['after' => ['items' => count($rows)]]);
    }

    public function find(string $id): Employee
    {
        return Employee::query()->find($id) ?? throw new ProblemException(404, 'not-found', 'Not found', 'That person isn’t on the payroll.');
    }

    /**
     * Check and tidy pay details. Empty sensitive fields keep what was stored (they are never sent back to be resent).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function clean(array $data, ?Employee $current): array
    {
        $fail = static fn (string $m): never => throw new ProblemException(422, 'validation', 'Some details need fixing', $m);
        $basis = (string) ($data['basis'] ?? $current->basis ?? 'salary');
        $out = [
            'basis' => $basis, 'frequency' => (string) ($data['frequency'] ?? $current->frequency ?? 'monthly'),
            'salary_minor' => $basis === 'salary' ? (int) ($data['salary_minor'] ?? 0) : null,
            'hourly_rate_minor' => $basis === 'hourly' ? (int) ($data['hourly_rate_minor'] ?? 0) : null,
            'hours_per_week' => (int) ($data['hours_per_week'] ?? $current->hours_per_week ?? 45),
            'medical_members' => (int) ($data['medical_members'] ?? $current->medical_members ?? 0),
            'bank' => isset($data['bank']) ? (string) $data['bank'] : $current?->bank,
            'bank_branch' => isset($data['bank_branch']) ? (string) $data['bank_branch'] : $current?->bank_branch,
            'bank_account_type' => isset($data['bank_account_type']) ? (string) $data['bank_account_type'] : $current?->bank_account_type,
            'date_of_birth' => isset($data['date_of_birth']) ? (string) $data['date_of_birth'] : $current?->date_of_birth?->toDateString(),
        ];
        foreach (['home_street', 'home_suburb', 'home_city', 'home_postal_code'] as $f) {
            if (array_key_exists($f, $data)) {
                $out[$f] = $data[$f] === null ? null : trim((string) $data[$f]);
            }
        }
        if ($basis === 'salary' && $out['salary_minor'] <= 0) {
            $fail('Give the monthly salary.');
        }
        if ($basis === 'hourly' && $out['hourly_rate_minor'] <= 0) {
            $fail('Give the rate per hour.');
        }
        if ($out['bank'] !== null && $out['bank_branch'] === null && isset(self::BRANCHES[$out['bank']])) {
            $out['bank_branch'] = self::BRANCHES[$out['bank']];
        }
        $tax = isset($data['tax_number']) ? preg_replace('/\D/', '', (string) $data['tax_number']) : '';
        if ($tax !== '' && $tax !== null) {
            Identifiers::taxNumber($tax) || $fail('That income tax number doesn’t look right. It has 10 digits; check it on the person’s SARS letter or eFiling.');
            $out['tax_number'] = $tax;
        }
        $id = isset($data['id_number']) ? preg_replace('/\D/', '', (string) $data['id_number']) : '';
        if ($id !== '' && $id !== null) {
            Identifiers::idNumber($id) || $fail('That ID number doesn’t look right. It has 13 digits; check it on the ID card or book.');
            $out['id_number'] = $id;
            $out['id_last4'] = substr($id, -4);
            $out['date_of_birth'] = Identifiers::birthDate($id);
        }
        $account = isset($data['bank_account']) ? preg_replace('/\D/', '', (string) $data['bank_account']) : '';
        if ($account !== '' && $account !== null) {
            (strlen($account) >= 6 && strlen($account) <= 16) || $fail('A bank account number has 6 to 16 digits.');
            $out['bank_account'] = $account;
            $out['bank_last4'] = substr($account, -4);
        }
        if ($out['date_of_birth'] === null && ($current?->date_of_birth === null)) {
            $fail('Give the ID number or the date of birth. The tax rebate depends on age.');
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private function present(Employee $e, ?StaffRef $ref): array
    {
        return [
            'id' => $e->id, 'staff_record_id' => $e->staff_record_id, 'employee_number' => $e->employee_number,
            'name' => $ref->name ?? 'Former staff', 'job_title' => $ref->jobTitle ?? '',
            'basis' => $e->basis, 'frequency' => $e->frequency, 'salary_minor' => $e->salary_minor, 'hourly_rate_minor' => $e->hourly_rate_minor, 'hours_per_week' => $e->hours_per_week,
            'has_tax_number' => $e->tax_number !== null, 'id_last4' => $e->id_last4, 'date_of_birth' => $e->date_of_birth?->toDateString(), 'medical_members' => $e->medical_members,
            'bank' => $e->bank, 'bank_name' => $e->bank !== null ? (self::BANKS[$e->bank] ?? $e->bank) : null, 'bank_last4' => $e->bank_last4, 'bank_branch' => $e->bank_branch,
            'bank_account_type' => $e->bank_account_type, 'status' => $e->status,
            'missing' => array_values(array_filter([$e->tax_number === null ? 'tax number' : null, $e->bank_account === null ? 'bank account' : null,
                $e->home_street === null || $e->home_postal_code === null ? 'home address' : null])),
            'has_home_address' => $e->home_street !== null, 'home_suburb' => $e->home_suburb, 'home_city' => $e->home_city, 'home_postal_code' => $e->home_postal_code,
        ];
    }
}
