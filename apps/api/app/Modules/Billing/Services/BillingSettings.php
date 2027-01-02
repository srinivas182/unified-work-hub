<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Billing\Models\Settings;
use App\Modules\Billing\Permissions;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Money\Vat;

/**
 * Each company's details for its quotes and invoices: legal name, VAT number,
 * address, numbering and terms (Sprint 22A). Until someone fills them in the
 * company's name is used and VAT is off.
 */
final readonly class BillingSettings
{
    public const FIELDS = ['legal_name', 'registration_number', 'vat_registered', 'vat_number', 'address', 'email', 'phone',
        'quote_prefix', 'quote_valid_days', 'quote_terms', 'prices_include_vat', 'quote_approval_from_minor', 'invoice_prefix', 'credit_prefix', 'invoice_due_days', 'invoice_terms', 'bank_details', 'reminders_on', 'reminder_days', 'part_payments_on', 'part_payment_min_minor'];

    public function __construct(private BillingAccess $access, private Organisations $organisations, private AuditTrail $audit) {}

    public function for(string $companyId): Settings
    {
        $settings = Settings::query()->where('company_id', $companyId)->first();

        return $settings instanceof Settings ? $settings : new Settings(['company_id' => $companyId, 'quote_prefix' => 'Q-', 'quote_valid_days' => 30, 'prices_include_vat' => false,
            'invoice_prefix' => 'INV-', 'credit_prefix' => 'CN-', 'invoice_due_days' => 30,
            'reminders_on' => true, 'reminder_days' => [-3, 0, 7, 14], 'part_payments_on' => false, 'part_payment_min_minor' => 5000]);
    }

    /** @return array<string, mixed> */
    public function show(string $companyId): array
    {
        $this->access->assert(Permissions::VIEW, $companyId, 'You can’t see this company’s billing details.');

        return $this->present($companyId, $this->for($companyId));
    }

    /**
     * @param  array<string, mixed>  $data  only the fields given change
     * @return array<string, mixed>
     */
    public function update(string $companyId, array $data): array
    {
        $this->access->assert(Permissions::SETTINGS, $companyId, 'You can’t change this company’s billing details.');
        $settings = $this->for($companyId);
        $before = array_intersect_key($settings->only(self::FIELDS), $data);
        $settings->fill(array_intersect_key($data, array_flip(self::FIELDS)));
        if ($settings->vat_registered === false) {
            $settings->vat_number = null;
        }
        $settings->updated_by = $this->access->userId();
        $settings->save();
        $this->audit->record('billing.settings.updated', 'company', $companyId, $companyId, ['before' => $before, 'after' => array_intersect_key($settings->only(self::FIELDS), $data)]);

        return $this->present($companyId, $settings);
    }

    /** @return array<string, mixed> */
    public function present(string $companyId, Settings $s): array
    {
        $brand = $this->organisations->mailBrand($companyId);

        return [
            'company_id' => $companyId,
            'company_name' => $brand->name,
            'logo_url' => $brand->logoUrl,
            'color' => $brand->toView()['color'],
            'legal_name' => $s->legal_name,
            'registration_number' => $s->registration_number,
            'vat_registered' => $s->vat_registered,
            'vat_number' => $s->vat_number,
            'vat_rate_bp' => Vat::standardRate(),
            'address' => $s->address,
            'email' => $s->email,
            'phone' => $s->phone,
            'quote_prefix' => $s->quote_prefix,
            'quote_valid_days' => $s->quote_valid_days,
            'quote_terms' => $s->quote_terms,
            'prices_include_vat' => $s->prices_include_vat,
            'quote_approval_from_minor' => $s->quote_approval_from_minor,
            'invoice_prefix' => $s->invoice_prefix ?? 'INV-',
            'credit_prefix' => $s->credit_prefix ?? 'CN-',
            'invoice_due_days' => $s->invoice_due_days ?? 30,
            'invoice_terms' => $s->invoice_terms,
            'bank_details' => $s->bank_details,
            'reminders_on' => $s->reminders_on ?? true,
            'reminder_days' => $s->reminder_days ?? [-3, 0, 7, 14],
            'part_payments_on' => (bool) ($s->part_payments_on ?? false),
            'part_payment_min_minor' => (int) ($s->part_payment_min_minor ?? 5000),
            'can_change' => $this->access->can(Permissions::SETTINGS, $companyId),
        ];
    }
}
