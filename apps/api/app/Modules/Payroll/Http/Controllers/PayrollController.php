<?php

declare(strict_types=1);

namespace App\Modules\Payroll\Http\Controllers;

use App\Modules\Payroll\Models\PayItem;
use App\Modules\Payroll\Permissions;
use App\Modules\Payroll\Services\Employees;
use App\Modules\Payroll\Services\PayItems;
use App\Modules\Payroll\Services\PayPreview;
use App\Modules\Payroll\Services\PayrollAccess;
use App\Modules\Payroll\Services\PayrollSetup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Payroll set-up: settings, earnings and deductions, and people's pay (Sprint 37A, ADR-0102). */
final readonly class PayrollController
{
    public function __construct(private PayrollSetup $setup, private PayItems $items, private Employees $employees, private PayrollAccess $access, private PayPreview $preview) {}

    public function settings(Request $request): JsonResponse
    {
        $company = $this->company($request);
        $s = $this->setup->settings($company);

        return response()->json(['data' => $s->only(['pay_day', 'paye_reference', 'uif_reference', 'sdl_reference', 'sdl'])]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $company = $this->company($request);
        $data = $request->validate(['pay_day' => ['required', 'integer', 'between:1,31'], 'paye_reference' => ['nullable', 'string', 'max:10'],
            'uif_reference' => ['nullable', 'string', 'max:10'], 'sdl_reference' => ['nullable', 'string', 'max:10'], 'sdl' => ['required', Rule::in(['auto', 'yes', 'no'])]]);
        $s = $this->setup->update($company, ['pay_day' => (int) $data['pay_day'], 'paye_reference' => self::upper($data['paye_reference'] ?? null),
            'uif_reference' => self::upper($data['uif_reference'] ?? null), 'sdl_reference' => self::upper($data['sdl_reference'] ?? null), 'sdl' => (string) $data['sdl']]);

        return response()->json(['data' => $s->only(['pay_day', 'paye_reference', 'uif_reference', 'sdl_reference', 'sdl'])]);
    }

    public function items(Request $request): JsonResponse
    {
        $company = $this->company($request);

        return response()->json(['data' => array_map(PayItems::present(...), $this->items->list($company, $request->boolean('archived')))]);
    }

    public function createItem(Request $request): JsonResponse
    {
        $company = $this->company($request);
        $data = $this->itemData($request, true);

        return response()->json(['data' => PayItems::present($this->items->create($company, $data))], 201);
    }

    public function updateItem(Request $request, string $item): JsonResponse
    {
        $model = $this->items->find($item);
        $data = $this->itemData($request, false);
        $updated = $this->items->update($model, [...$data, 'archived' => $request->boolean('archived')]);

        return response()->json(['data' => PayItems::present($updated)]);
    }

    public function employees(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->employees->list($this->company($request))]);
    }

    public function addEmployee(Request $request): JsonResponse
    {
        $company = $this->company($request);
        $staff = (string) $request->validate(['staff_record_id' => ['required', 'uuid']])['staff_record_id'];
        $employee = $this->employees->add($company, $staff, $this->payData($request));

        return response()->json(['data' => $this->employees->show($employee)], 201);
    }

    public function employee(string $employee): JsonResponse
    {
        return response()->json(['data' => $this->employees->show($this->employees->find($employee))]);
    }

    public function updateEmployee(Request $request, string $employee): JsonResponse
    {
        $model = $this->employees->find($employee);
        $this->employees->update($model, $this->payData($request));

        return response()->json(['data' => $this->employees->show($model->refresh())]);
    }

    public function setItems(Request $request, string $employee): JsonResponse
    {
        $model = $this->employees->find($employee);
        $data = $request->validate(['items' => ['present', 'array', 'max:40'], 'items.*.item_id' => ['required', 'uuid'],
            'items.*.amount_minor' => ['nullable', 'integer', 'min:0', 'max:100000000000'], 'items.*.percent_bp' => ['nullable', 'integer', 'min:0', 'max:10000']]);
        $this->employees->setItems($model, array_map(static fn (array $r): array => ['item_id' => (string) $r['item_id'],
            'amount_minor' => isset($r['amount_minor']) ? (int) $r['amount_minor'] : null, 'percent_bp' => isset($r['percent_bp']) ? (int) $r['percent_bp'] : null], array_values((array) $data['items'])));

        return response()->json(['data' => $this->employees->show($model)]);
    }

    /** What someone would get on a pay date, with overtime and once-off amounts (Sprint 37B). */
    public function preview(Request $request, string $employee): JsonResponse
    {
        $model = $this->employees->find($employee);
        $data = $request->validate([
            'pay_date' => ['required', 'date_format:Y-m-d'], 'hours' => ['nullable', 'integer', 'between:0,400'],
            'overtime_hours' => ['nullable', 'numeric', 'between:0,200'], 'double_hours' => ['nullable', 'numeric', 'between:0,200'],
            'extras' => ['nullable', 'array', 'max:20'], 'extras.*.item_id' => ['required', 'uuid'], 'extras.*.amount_minor' => ['required', 'integer', 'min:1', 'max:100000000000'],
        ]);
        $extras = array_map(static fn (array $x): array => ['item_id' => (string) $x['item_id'], 'amount_minor' => (int) $x['amount_minor']], array_values((array) ($data['extras'] ?? [])));
        $time = array_filter(['hours' => isset($data['hours']) ? (int) $data['hours'] : null, 'overtime_hours' => (float) ($data['overtime_hours'] ?? 0),
            'double_hours' => (float) ($data['double_hours'] ?? 0)], static fn ($v): bool => $v !== null);

        return response()->json(['data' => $this->preview->preview($model, (string) $data['pay_date'], $extras, $time)]);
    }

    /** @return array<string, mixed> */
    private function payData(Request $request): array
    {
        return $request->validate([
            'basis' => ['required', Rule::in(['salary', 'hourly'])], 'frequency' => ['required', Rule::in(['monthly', 'fortnightly', 'weekly'])],
            'salary_minor' => ['nullable', 'integer', 'min:0', 'max:100000000000'], 'hourly_rate_minor' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'hours_per_week' => ['required', 'integer', 'between:1,80'], 'medical_members' => ['required', 'integer', 'between:0,20'],
            'tax_number' => ['nullable', 'string', 'max:20'], 'id_number' => ['nullable', 'string', 'max:20'], 'date_of_birth' => ['nullable', 'date_format:Y-m-d', 'before:today'],
            'bank' => ['nullable', Rule::in(array_keys(Employees::BANKS))], 'bank_account' => ['nullable', 'string', 'max:24'], 'bank_branch' => ['nullable', 'regex:/^\d{6}$/'],
            'bank_account_type' => ['nullable', Rule::in(['cheque', 'savings', 'transmission'])],
        ]);
    }

    /** @return array{kind: string, name: string, sars_code: string|null, taxable_bp: int, uif: bool, reduces_tax: bool, calc: string} */
    private function itemData(Request $request, bool $creating): array
    {
        $data = $request->validate([
            'kind' => [$creating ? 'required' : 'sometimes', Rule::in(PayItem::KINDS)], 'name' => ['required', 'string', 'min:2', 'max:80'],
            'sars_code' => ['nullable', 'regex:/^\d{4}$/'], 'taxable_bp' => ['required', 'integer', 'between:0,10000'], 'uif' => ['required', 'boolean'],
            'reduces_tax' => ['required', 'boolean'], 'calc' => ['required', Rule::in(['fixed', 'percent'])],
        ]);

        return ['kind' => (string) ($data['kind'] ?? 'earning'), 'name' => trim((string) $data['name']), 'sars_code' => isset($data['sars_code']) ? (string) $data['sars_code'] : null,
            'taxable_bp' => (int) $data['taxable_bp'], 'uif' => (bool) $data['uif'], 'reduces_tax' => (bool) $data['reduces_tax'], 'calc' => (string) $data['calc']];
    }

    private function company(Request $request): string
    {
        $company = (string) $request->validate(['company_id' => ['required', 'uuid']])['company_id'];
        $this->access->assert(Permissions::MANAGE, $company, 'Only people who manage payroll can see this.');

        return $company;
    }

    private static function upper(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? strtoupper(trim($value)) : null;
    }
}
