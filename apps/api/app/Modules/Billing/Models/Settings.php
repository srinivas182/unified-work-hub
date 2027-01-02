<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A company's details for quotes and invoices (Sprint 22A).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string|null $legal_name
 * @property string|null $registration_number
 * @property bool|null $vat_registered
 * @property string|null $vat_number
 * @property string|null $address
 * @property string|null $email
 * @property string|null $phone
 * @property string $quote_prefix
 * @property int $quote_valid_days
 * @property string|null $quote_terms
 * @property bool $prices_include_vat
 * @property string $invoice_prefix
 * @property string $credit_prefix
 * @property int $invoice_due_days
 * @property string|null $invoice_terms
 * @property string|null $bank_details
 * @property bool $reminders_on
 * @property bool $part_payments_on
 * @property int $part_payment_min_minor
 * @property list<int> $reminder_days days from the due date; negative is before
 * @property int|null $quote_approval_from_minor quotes from this total need approval; null: none do
 * @property int|null $statement_day 1–28: statements go out each month on this day (Sprint 34C)
 * @property string|null $updated_by
 */
final class Settings extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected $table = 'billing_settings';

    protected $fillable = ['company_id', 'legal_name', 'registration_number', 'vat_registered', 'vat_number', 'address', 'email', 'phone',
        'quote_prefix', 'quote_valid_days', 'quote_terms', 'prices_include_vat', 'quote_approval_from_minor', 'invoice_prefix', 'credit_prefix', 'invoice_due_days', 'invoice_terms', 'bank_details', 'reminders_on', 'reminder_days', 'updated_by', 'statement_day', 'part_payments_on', 'part_payment_min_minor'];

    protected function casts(): array
    {
        return ['vat_registered' => 'boolean', 'prices_include_vat' => 'boolean', 'quote_valid_days' => 'integer', 'quote_approval_from_minor' => 'integer', 'invoice_due_days' => 'integer', 'reminders_on' => 'boolean', 'reminder_days' => 'array', 'part_payments_on' => 'boolean', 'part_payment_min_minor' => 'integer'];
    }
}
