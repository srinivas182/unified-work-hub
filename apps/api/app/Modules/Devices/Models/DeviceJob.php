<?php

declare(strict_types=1);

namespace App\Modules\Devices\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A ticket about a device (Sprint 28C).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $device_id
 * @property string $job_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class DeviceJob extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected $table = 'devices_job_links';

    protected $fillable = ['company_id', 'device_id', 'job_id'];

    protected function casts(): array
    {
        return [];
    }
}
