<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An invoice or a credit note (Sprint 22C). Drafts have no number; issued
 * ones can't change.
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $kind invoice | credit_note
 * @property string|null $number
 * @property string $status draft | issued
 * @property string|null $credited_invoice_id
 * @property string|null $credit_reason
 * @property string|null $client_id
 * @property string|null $deal_id
 * @property string|null $quote_id
 * @property array<string, string|null> $bill_to
 * @property string|null $title
 * @property Carbon $issued_on
 * @property Carbon|null $due_on
 * @property bool $prices_include_vat
 * @property bool $vat_registered
 * @property string $currency
 * @property string|null $notes
 * @property string|null $terms
 * @property int $subtotal_minor
 * @property int $vat_minor
 * @property int $total_minor
 * @property int $lock_version
 * @property Carbon|null $issued_at
 * @property string|null $issued_by
 * @property string|null $created_by
 * @property string|null $updated_by
 * @property string|null $recurring_id the repeat schedule that made it
 * @property bool $is_deposit a deposit asked for on an accepted quote
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class Invoice extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const INVOICE = 'invoice';

    public const CREDIT_NOTE = 'credit_note';

    public const DRAFT = 'draft';

    public const ISSUED = 'issued';

    protected bool $companyScoped = true;

    protected $table = 'billing_invoices';

    protected $fillable = ['company_id', 'kind', 'number', 'status', 'credited_invoice_id', 'credit_reason', 'client_id', 'deal_id', 'quote_id', 'bill_to', 'title',
        'issued_on', 'due_on', 'prices_include_vat', 'vat_registered', 'currency', 'notes', 'terms', 'subtotal_minor', 'vat_minor', 'total_minor', 'lock_version',
        'issued_at', 'issued_by', 'created_by', 'updated_by', 'recurring_id', 'is_deposit'];

    protected function casts(): array
    {
        return ['bill_to' => 'array', 'issued_on' => 'date', 'due_on' => 'date', 'prices_include_vat' => 'boolean', 'vat_registered' => 'boolean',
            'subtotal_minor' => 'integer', 'vat_minor' => 'integer', 'total_minor' => 'integer', 'lock_version' => 'integer', 'issued_at' => 'datetime', 'is_deposit' => 'boolean'];
    }
}
