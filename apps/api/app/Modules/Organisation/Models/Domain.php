<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A web address served by this cell. Routing data, read before the tenant is
 * known; only the Organisation module touches it.
 *
 * @property string $id
 * @property string $group_id
 * @property string|null $company_id
 * @property string $host
 * @property string $kind
 * @property bool $is_primary
 */
final class Domain extends Model
{
    use HasUuids;

    public const KIND_PLATFORM = 'platform';

    public const KIND_CUSTOM = 'custom';

    protected $fillable = ['group_id', 'company_id', 'host', 'kind', 'is_primary', 'verified_at'];

    protected function casts(): array
    {
        return ['is_primary' => 'boolean', 'verified_at' => 'datetime'];
    }
}
