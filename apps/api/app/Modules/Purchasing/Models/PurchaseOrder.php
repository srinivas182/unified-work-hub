<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A purchase order to a supplier (Sprint 23A).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $number
 * @property string $status
 * @property string|null $request_id
 * @property array{name?: string, email?: string|null, phone?: string|null, address?: string|null, vat_number?: string|null} $supplier
 * @property string|null $job_id
 * @property string|null $title
 * @property string|null $deliver_to
 * @property Carbon|null $expected_on
 * @property string|null $notes
 * @property string|null $terms
 * @property bool $prices_include_vat
 * @property bool $vat_registered
 * @property string $currency
 * @property int $subtotal_minor
 * @property int $vat_minor
 * @property int $total_minor
 * @property int $received_minor
 * @property Carbon|null $sent_at
 * @property string|null $sent_via
 * @property string|null $closed_reason
 * @property string|null $supplier_id
 * @property string|null $supplier_answer
 * @property Carbon|null $supplier_answered_at
 * @property Carbon|null $supplier_promised_on
 * @property string|null $supplier_note
 * @property string|null $created_by
 * @property string|null $updated_by
 * @property int $lock_version
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class PurchaseOrder extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected $table = 'purchasing_orders';

    protected $fillable = ['company_id', 'number', 'status', 'request_id', 'supplier', 'job_id', 'title', 'deliver_to', 'expected_on', 'notes', 'terms', 'prices_include_vat', 'vat_registered', 'currency', 'subtotal_minor', 'vat_minor', 'total_minor', 'received_minor', 'sent_at', 'sent_via', 'closed_reason', 'supplier_id', 'supplier_answer', 'supplier_answered_at', 'supplier_promised_on', 'supplier_note', 'created_by', 'updated_by', 'lock_version'];

    public const DRAFT = 'draft';

    public const SENT = 'sent';

    public const PART_RECEIVED = 'part_received';

    public const RECEIVED = 'received';

    public const CLOSED = 'closed';

    public const CANCELLED = 'cancelled';

    protected function casts(): array
    {
        return ['supplier' => 'array', 'expected_on' => 'date', 'prices_include_vat' => 'boolean', 'vat_registered' => 'boolean', 'subtotal_minor' => 'integer', 'vat_minor' => 'integer', 'total_minor' => 'integer', 'received_minor' => 'integer', 'sent_at' => 'datetime', 'supplier_answered_at' => 'datetime', 'supplier_promised_on' => 'date', 'lock_version' => 'integer'];
    }
}
