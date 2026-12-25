<?php

declare(strict_types=1);

namespace App\Modules\Stock\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Something to reorder: buy it, or fill a van from the store (Sprint 40B).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $item_id
 * @property string|null $location_id
 * @property string $kind
 * @property string $state
 * @property int $on_hand_milli
 * @property int $suggested_milli
 * @property string|null $request_id
 * @property string|null $request_number
 * @property Carbon $raised_at
 * @property Carbon|null $closed_at
 * @property string|null $closed_by
 */
final class Reorder extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const LIVE = ['open', 'requested'];

    protected $table = 'stock_reorders';

    protected $fillable = ['company_id', 'item_id', 'location_id', 'kind', 'state', 'on_hand_milli', 'suggested_milli', 'request_id', 'request_number', 'raised_at', 'closed_at', 'closed_by'];

    protected function casts(): array
    {
        return ['on_hand_milli' => 'integer', 'suggested_milli' => 'integer', 'raised_at' => 'datetime', 'closed_at' => 'datetime'];
    }
}
