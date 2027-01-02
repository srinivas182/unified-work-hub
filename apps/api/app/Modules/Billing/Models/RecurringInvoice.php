<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A repeat schedule for an invoice (Batch C, ADR-0171): a snapshot of the
 * invoice to make and how often. The daily run makes each date once.
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string|null $source_invoice_id
 * @property string|null $client_id
 * @property array<string, string|null> $bill_to
 * @property string|null $title
 * @property bool $prices_include_vat
 * @property string|null $notes
 * @property string|null $terms
 * @property list<array{kind: string, description: string, item_id: string|null, quantity_milli: int, unit: string|null, unit_price_minor: int, discount_bp: int, vat_code: string}> $lines
 * @property int $due_days
 * @property string $frequency weekly | monthly | quarterly | yearly
 * @property int|null $day_of_month
 * @property Carbon $starts_on
 * @property Carbon|null $ends_on
 * @property int|null $max_count
 * @property string $mode issue | draft
 * @property bool $send_email
 * @property string|null $email_to
 * @property string $status active | paused | stopped | finished
 * @property int $next_index
 * @property Carbon|null $next_on
 * @property int $made_count
 * @property string|null $problem
 * @property int $lock_version
 * @property string $created_by
 * @property string|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class RecurringInvoice extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const FREQUENCIES = ['weekly', 'monthly', 'quarterly', 'yearly'];

    public const ACTIVE = 'active';

    public const PAUSED = 'paused';

    public const STOPPED = 'stopped';

    public const FINISHED = 'finished';

    protected bool $companyScoped = true;

    protected $table = 'billing_recurring_invoices';

    protected $fillable = ['company_id', 'source_invoice_id', 'client_id', 'bill_to', 'title', 'prices_include_vat', 'notes', 'terms', 'lines', 'due_days',
        'frequency', 'day_of_month', 'starts_on', 'ends_on', 'max_count', 'mode', 'send_email', 'email_to', 'status', 'next_index', 'next_on', 'made_count',
        'problem', 'lock_version', 'created_by', 'updated_by'];

    protected function casts(): array
    {
        return ['bill_to' => 'array', 'lines' => 'array', 'prices_include_vat' => 'boolean', 'due_days' => 'integer', 'day_of_month' => 'integer',
            'starts_on' => 'date', 'ends_on' => 'date', 'max_count' => 'integer', 'send_email' => 'boolean', 'next_index' => 'integer', 'next_on' => 'date',
            'made_count' => 'integer', 'lock_version' => 'integer'];
    }
}
