<?php

declare(strict_types=1);

namespace App\Modules\Devices\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A client's device (Sprint 28C).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $client_id
 * @property string $name
 * @property string $kind
 * @property string|null $make_model
 * @property string|null $serial
 * @property string|null $site
 * @property string|null $used_by
 * @property Carbon|null $purchased_on
 * @property Carbon|null $warranty_ends_on
 * @property string|null $notes
 * @property list<string> $reminded
 * @property Carbon|null $archived_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class Device extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected $table = 'devices_devices';

    protected $fillable = ['company_id', 'client_id', 'name', 'kind', 'make_model', 'serial', 'site', 'used_by', 'purchased_on', 'warranty_ends_on', 'notes', 'reminded', 'archived_at'];

    protected function casts(): array
    {
        return ['purchased_on' => 'date', 'warranty_ends_on' => 'date', 'reminded' => 'array', 'archived_at' => 'datetime'];
    }
}
