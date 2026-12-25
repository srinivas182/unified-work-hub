<?php

declare(strict_types=1);

namespace App\Modules\Stock\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * How many of an item are in one place, and that place's own reorder levels (Sprint 40A).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $item_id
 * @property string $location_id
 * @property int $on_hand_milli
 * @property int|null $min_milli
 * @property int|null $max_milli
 * @property Carbon|null $counted_at
 */
final class Level extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'stock_levels';

    protected $fillable = ['company_id', 'item_id', 'location_id', 'on_hand_milli', 'min_milli', 'max_milli', 'counted_at'];

    protected function casts(): array
    {
        return ['on_hand_milli' => 'integer', 'min_milli' => 'integer', 'max_milli' => 'integer', 'counted_at' => 'datetime'];
    }
}
