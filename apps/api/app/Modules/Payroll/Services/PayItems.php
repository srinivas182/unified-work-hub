<?php

declare(strict_types=1);

namespace App\Modules\Payroll\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Payroll\Models\PayItem;
use App\Modules\Payroll\Permissions;
use App\Support\Http\ProblemException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** A company's earnings, deductions and employer contributions (Sprint 37A). */
final readonly class PayItems
{
    public function __construct(private PayrollAccess $access, private PayrollSetup $setup, private AuditTrail $audit) {}

    /** @return list<PayItem> */
    public function list(string $companyId, bool $archived = false): array
    {
        $this->access->assert(Permissions::MANAGE, $companyId, 'Only people who manage payroll can see this.');
        $this->setup->settings($companyId);

        return array_values(PayItem::query()->where('company_id', $companyId)->when(! $archived, fn ($q) => $q->whereNull('archived_at'))
            ->orderByRaw("case kind when 'earning' then 0 when 'deduction' then 1 else 2 end")->orderByDesc('system')->orderBy('name')->get()->all());
    }

    /**
     * @param  array{kind: string, name: string, sars_code: string|null, taxable_bp: int, uif: bool, reduces_tax: bool, calc: string}  $data
     */
    public function create(string $companyId, array $data): PayItem
    {
        $this->access->assert(Permissions::MANAGE, $companyId, 'Only people who manage payroll can add earnings and deductions.');
        $this->setup->settings($companyId);
        $this->assertUnique($companyId, $data['name'], null);
        $item = PayItem::query()->create([...$data, 'company_id' => $companyId, 'key' => 'custom-'.Str::lower(Str::random(8)), 'system' => false]);
        $this->audit->record('payroll.item.created', 'pay_item', $item->id, $companyId, ['after' => ['name' => $item->name, 'kind' => $item->kind]]);

        return $item;
    }

    /**
     * @param  array{name: string, sars_code: string|null, taxable_bp: int, uif: bool, reduces_tax: bool, calc: string, archived: bool}  $data
     */
    public function update(PayItem $item, array $data): PayItem
    {
        $this->access->assert(Permissions::MANAGE, $item->company_id, 'Only people who manage payroll can change earnings and deductions.');
        if ($item->system && ($data['archived'] || $data['calc'] !== $item->calc)) {
            throw new ProblemException(409, 'system-item', 'This one is needed', $item->name.' is part of every payslip. You can rename it, but not put it away.');
        }
        $this->assertUnique($item->company_id, $data['name'], $item->id);
        $before = $item->only(['name', 'sars_code', 'taxable_bp', 'uif', 'reduces_tax', 'calc', 'archived_at']);
        $archived = $data['archived'];
        unset($data['archived']);
        $item->update([...$data, 'archived_at' => $archived ? ($item->archived_at ?? Carbon::now()) : null]);
        $this->audit->record('payroll.item.changed', 'pay_item', $item->id, $item->company_id, ['before' => $before, 'after' => $item->only(array_keys($before))]);

        return $item;
    }

    public function find(string $id): PayItem
    {
        return PayItem::query()->find($id) ?? throw new ProblemException(404, 'not-found', 'Not found', 'That earning or deduction isn’t here.');
    }

    private function assertUnique(string $companyId, string $name, ?string $except): void
    {
        $taken = PayItem::query()->where('company_id', $companyId)->whereRaw('lower(name) = ?', [mb_strtolower(trim($name))])
            ->when($except !== null, fn ($q) => $q->whereKeyNot($except))->exists();
        if ($taken) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'There’s already one called “'.trim($name).'”.');
        }
    }

    /** @return array<string, mixed> */
    public static function present(PayItem $i): array
    {
        return ['id' => $i->id, 'key' => $i->key, 'kind' => $i->kind, 'name' => $i->name, 'sars_code' => $i->sars_code, 'taxable_bp' => $i->taxable_bp, 'uif' => $i->uif,
            'reduces_tax' => $i->reduces_tax, 'calc' => $i->calc, 'system' => $i->system, 'archived' => $i->archived_at !== null];
    }
}
