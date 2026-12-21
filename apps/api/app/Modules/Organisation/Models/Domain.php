<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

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
 * @property string $status
 * @property string|null $provider_id
 * @property list<array{type: string, name: string, value: string, purpose: string}>|null $dns_records
 * @property string|null $failure_reason
 * @property Carbon|null $verified_at
 * @property Carbon|null $last_checked_at
 */
final class Domain extends Model
{
    use HasUuids;

    public const KIND_PLATFORM = 'platform';

    public const KIND_CUSTOM = 'custom';

    public const STATUS_PENDING = 'pending';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_FAILED = 'failed';

    protected $fillable = ['group_id', 'company_id', 'host', 'kind', 'is_primary', 'verified_at', 'status', 'provider_id', 'dns_records', 'failure_reason', 'last_checked_at'];

    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
            'verified_at' => 'datetime',
            'last_checked_at' => 'datetime',
            'dns_records' => 'array',
        ];
    }
}
