<?php

declare(strict_types=1);

namespace App\Modules\Payroll\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Payroll\Models\PayItem;
use App\Modules\Payroll\Models\PaySettings;
use App\Modules\Payroll\Permissions;
use App\Support\Http\ProblemException;
use Illuminate\Support\Facades\DB;

/**
 * A company's payroll settings and its starting earnings and deductions (Sprint 37A, ADR-0102).
 * The SARS source codes are those used on IRP5 certificates.
 */
final readonly class PayrollSetup
{
    /** The earnings and deductions every company starts with; each can be changed or put away, and more added. */
    public const DEFAULTS = [
        ['key' => 'basic', 'kind' => 'earning', 'name' => 'Basic salary', 'sars_code' => '3601', 'taxable_bp' => 10000, 'uif' => true, 'reduces_tax' => false, 'calc' => 'fixed', 'system' => true],
        ['key' => 'overtime', 'kind' => 'earning', 'name' => 'Overtime', 'sars_code' => '3607', 'taxable_bp' => 10000, 'uif' => true, 'reduces_tax' => false, 'calc' => 'fixed', 'system' => true],
        ['key' => 'commission', 'kind' => 'earning', 'name' => 'Commission', 'sars_code' => '3606', 'taxable_bp' => 10000, 'uif' => false, 'reduces_tax' => false, 'calc' => 'fixed', 'system' => false],
        ['key' => 'bonus', 'kind' => 'earning', 'name' => 'Bonus', 'sars_code' => '3605', 'taxable_bp' => 10000, 'uif' => true, 'reduces_tax' => false, 'calc' => 'fixed', 'system' => false],
        ['key' => 'travel_allowance', 'kind' => 'earning', 'name' => 'Travel allowance', 'sars_code' => '3701', 'taxable_bp' => 8000, 'uif' => false, 'reduces_tax' => false, 'calc' => 'fixed', 'system' => false],
        ['key' => 'cellphone_allowance', 'kind' => 'earning', 'name' => 'Cellphone allowance', 'sars_code' => '3713', 'taxable_bp' => 10000, 'uif' => true, 'reduces_tax' => false, 'calc' => 'fixed', 'system' => false],
        ['key' => 'pension_employee', 'kind' => 'deduction', 'name' => 'Pension fund', 'sars_code' => '4001', 'taxable_bp' => 10000, 'uif' => false, 'reduces_tax' => true, 'calc' => 'percent', 'system' => false],
        ['key' => 'retirement_annuity', 'kind' => 'deduction', 'name' => 'Retirement annuity', 'sars_code' => '4006', 'taxable_bp' => 10000, 'uif' => false, 'reduces_tax' => true, 'calc' => 'fixed', 'system' => false],
        ['key' => 'medical_aid', 'kind' => 'deduction', 'name' => 'Medical aid', 'sars_code' => '4005', 'taxable_bp' => 10000, 'uif' => false, 'reduces_tax' => false, 'calc' => 'fixed', 'system' => false],
        ['key' => 'loan_repayment', 'kind' => 'deduction', 'name' => 'Staff loan repayment', 'sars_code' => null, 'taxable_bp' => 10000, 'uif' => false, 'reduces_tax' => false, 'calc' => 'fixed', 'system' => false],
        ['key' => 'garnishee', 'kind' => 'deduction', 'name' => 'Garnishee order', 'sars_code' => null, 'taxable_bp' => 10000, 'uif' => false, 'reduces_tax' => false, 'calc' => 'fixed', 'system' => false],
        ['key' => 'pension_employer', 'kind' => 'employer', 'name' => 'Pension fund (company)', 'sars_code' => '3817', 'taxable_bp' => 10000, 'uif' => false, 'reduces_tax' => true, 'calc' => 'percent', 'system' => false],
        ['key' => 'medical_aid_employer', 'kind' => 'employer', 'name' => 'Medical aid (company)', 'sars_code' => '3810', 'taxable_bp' => 10000, 'uif' => false, 'reduces_tax' => false, 'calc' => 'fixed', 'system' => false],
    ];

    public function __construct(private PayrollAccess $access, private AuditTrail $audit) {}

    /** The settings, made with the starting earnings and deductions the first time a company opens payroll. */
    public function settings(string $companyId): PaySettings
    {
        $settings = PaySettings::query()->where('company_id', $companyId)->first();
        if ($settings !== null) {
            return $settings;
        }

        return DB::transaction(function () use ($companyId): PaySettings {
            foreach (self::DEFAULTS as $item) {
                PayItem::query()->firstOrCreate(['company_id' => $companyId, 'key' => $item['key']], $item);
            }

            return PaySettings::query()->firstOrCreate(['company_id' => $companyId], ['pay_day' => 25, 'sdl' => 'auto', 'needs_approval' => false]);
        });
    }

    /**
     * @param  array{pay_day: int, paye_reference: string|null, uif_reference: string|null, sdl_reference: string|null, sdl: string, contact_name: string|null, contact_phone: string|null, contact_email: string|null, sic7: string|null, street: string|null, suburb: string|null, city: string|null, postal_code: string|null, needs_approval: bool}  $data
     */
    public function update(string $companyId, array $data): PaySettings
    {
        $this->access->assert(Permissions::MANAGE, $companyId, 'Only people who manage payroll can change its settings.');
        $settings = $this->settings($companyId);
        foreach (['paye_reference' => '/^7\d{9}$/', 'uif_reference' => '/^U\d{9}$/', 'sdl_reference' => '/^L\d{9}$/'] as $field => $pattern) {
            if ($data[$field] !== null && preg_match($pattern, $data[$field]) !== 1) {
                throw new ProblemException(422, 'validation', 'Some details need fixing', match ($field) {
                    'paye_reference' => 'A PAYE reference is 10 digits starting with 7.',
                    'uif_reference' => 'A UIF reference is U followed by 9 digits.',
                    default => 'An SDL reference is L followed by 9 digits.',
                });
            }
        }
        $before = $settings->only(array_keys($data));
        $settings->update($data);
        $this->audit->record('payroll.settings.changed', 'company', $companyId, $companyId, ['before' => $before, 'after' => $settings->only(array_keys($data))]);

        return $settings;
    }
}
