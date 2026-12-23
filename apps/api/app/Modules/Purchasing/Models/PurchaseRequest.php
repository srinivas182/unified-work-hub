<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Someone asking to buy something, with photos, waiting for or past approval (Sprint 23A).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $number
 * @property string $status
 * @property string $title
 * @property string|null $reason
 * @property Carbon|null $needed_by
 * @property string|null $supplier_name
 * @property string|null $supplier_email
 * @property string|null $supplier_phone
 * @property string|null $supplier_id
 * @property string|null $job_id
 * @property bool $prices_include_vat
 * @property bool $vat_registered
 * @property int $subtotal_minor
 * @property int $vat_minor
 * @property int $total_minor
 * @property string|null $approval_request_id
 * @property Carbon|null $decided_at
 * @property string|null $order_id
 * @property string $requested_by
 * @property int $lock_version
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class PurchaseRequest extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected $table = 'purchasing_requests';

    protected $fillable = ['company_id', 'number', 'status', 'title', 'reason', 'needed_by', 'supplier_name', 'supplier_email', 'supplier_phone', 'supplier_id', 'job_id', 'prices_include_vat', 'vat_registered', 'subtotal_minor', 'vat_minor', 'total_minor', 'approval_request_id', 'decided_at', 'order_id', 'requested_by', 'lock_version'];

    public const DRAFT = 'draft';

    public const AWAITING_APPROVAL = 'awaiting_approval';

    public const APPROVED = 'approved';

    public const DECLINED = 'declined';

    public const ORDERED = 'ordered';

    public const CANCELLED = 'cancelled';

    protected function casts(): array
    {
        return ['needed_by' => 'date', 'prices_include_vat' => 'boolean', 'vat_registered' => 'boolean', 'subtotal_minor' => 'integer', 'vat_minor' => 'integer', 'total_minor' => 'integer', 'decided_at' => 'datetime', 'lock_version' => 'integer'];
    }
}
