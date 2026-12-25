<?php

declare(strict_types=1);

namespace App\Modules\Stock\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Something the company keeps in stock (Sprint 40A).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $sku
 * @property string $name
 * @property string $unit
 * @property string|null $barcode
 * @property string|null $category
 * @property int $cost_minor
 * @property int|null $sell_price_minor
 * @property string|null $supplier_id
 * @property string|null $supplier_name
 * @property int|null $reorder_level_milli
 * @property int|null $reorder_to_milli
 * @property string|null $notes
 * @property bool $archived
 * @property string|null $created_by
 * @property string|null $updated_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class Item extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'stock_items';

    protected $fillable = ['company_id', 'sku', 'name', 'unit', 'barcode', 'category', 'cost_minor', 'sell_price_minor', 'supplier_id', 'supplier_name',
        'reorder_level_milli', 'reorder_to_milli', 'notes', 'archived', 'created_by', 'updated_by'];

    protected function casts(): array
    {
        return ['cost_minor' => 'integer', 'sell_price_minor' => 'integer', 'reorder_level_milli' => 'integer', 'reorder_to_milli' => 'integer', 'archived' => 'boolean'];
    }

    /** @return HasMany<Level, $this> */
    public function levels(): HasMany
    {
        return $this->hasMany(Level::class, 'item_id');
    }
}
