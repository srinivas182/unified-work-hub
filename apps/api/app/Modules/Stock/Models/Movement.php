<?php

declare(strict_types=1);

namespace App\Modules\Stock\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One change to the stock in one place. Never edited: a mistake is put right by another movement (Sprint 40A).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $item_id
 * @property string $location_id
 * @property string $kind
 * @property int $quantity_milli
 * @property int $unit_cost_minor
 * @property int $value_minor
 * @property int $on_hand_after_milli
 * @property string|null $job_id
 * @property string|null $order_id
 * @property string|null $receipt_id
 * @property string|null $pair_id
 * @property string|null $reason
 * @property string|null $by_user
 * @property string|null $client_ref
 * @property Carbon $occurred_at
 * @property Carbon $created_at
 */
final class Movement extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const KINDS = ['received', 'used', 'returned', 'moved_in', 'moved_out', 'adjusted', 'counted'];

    public const UPDATED_AT = null;

    protected $table = 'stock_movements';

    protected $fillable = ['company_id', 'item_id', 'location_id', 'kind', 'quantity_milli', 'unit_cost_minor', 'value_minor', 'on_hand_after_milli',
        'job_id', 'order_id', 'receipt_id', 'pair_id', 'reason', 'by_user', 'occurred_at', 'client_ref'];

    protected function casts(): array
    {
        return ['quantity_milli' => 'integer', 'unit_cost_minor' => 'integer', 'value_minor' => 'integer', 'on_hand_after_milli' => 'integer', 'occurred_at' => 'datetime'];
    }
}
