<?php

declare(strict_types=1);

namespace App\Modules\Assets\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A trip in a vehicle, for the logbook (Sprint 41B).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $asset_id
 * @property string $driver_id
 * @property Carbon $trip_on
 * @property string $from_place
 * @property string $to_place
 * @property string $purpose
 * @property string|null $reason
 * @property int $odometer_start
 * @property int $odometer_end
 * @property string|null $job_id
 * @property string|null $client_ref
 * @property Carbon $created_at
 */
final class Trip extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'asset_trips';

    protected $fillable = ['company_id', 'asset_id', 'driver_id', 'trip_on', 'from_place', 'to_place', 'purpose', 'reason', 'odometer_start', 'odometer_end', 'job_id', 'client_ref'];

    protected function casts(): array
    {
        return ['trip_on' => 'date', 'odometer_start' => 'integer', 'odometer_end' => 'integer'];
    }
}
