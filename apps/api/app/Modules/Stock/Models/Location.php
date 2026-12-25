<?php

declare(strict_types=1);

namespace App\Modules\Stock\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Where stock is kept: a store, a van or a site (Sprint 40A).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $name
 * @property string $kind
 * @property string|null $holder_id
 * @property bool $archived
 * @property bool $receives_deliveries
 */
final class Location extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const KINDS = ['store', 'van', 'site'];

    protected $table = 'stock_locations';

    protected $fillable = ['company_id', 'name', 'kind', 'holder_id', 'archived', 'receives_deliveries'];

    protected function casts(): array
    {
        return ['archived' => 'boolean', 'receives_deliveries' => 'boolean'];
    }
}
