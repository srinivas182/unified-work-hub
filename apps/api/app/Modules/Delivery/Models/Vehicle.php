<?php

declare(strict_types=1);

namespace App\Modules\Delivery\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A vehicle and its paperwork dates (Sprint 28B-2).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $registration
 * @property string|null $description
 * @property string|null $driver_id
 * @property Carbon|null $disc_expires_on
 * @property Carbon|null $service_due_on
 * @property Carbon|null $roadworthy_expires_on
 * @property list<string> $reminded
 * @property Carbon|null $archived_at
 * @property string|null $moved_to_asset_id
 */
final class Vehicle extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected $table = 'delivery_vehicles';

    protected $fillable = ['company_id', 'registration', 'description', 'driver_id', 'disc_expires_on', 'service_due_on', 'roadworthy_expires_on', 'reminded', 'archived_at', 'moved_to_asset_id'];

    protected function casts(): array
    {
        return ['disc_expires_on' => 'date', 'service_due_on' => 'date', 'roadworthy_expires_on' => 'date', 'reminded' => 'array', 'archived_at' => 'datetime'];
    }
}
