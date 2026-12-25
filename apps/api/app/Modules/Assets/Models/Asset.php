<?php

declare(strict_types=1);

namespace App\Modules\Assets\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A piece of the company's equipment, or a vehicle (Sprint 41A).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $tag
 * @property string $name
 * @property string $kind
 * @property string|null $category
 * @property string|null $make
 * @property string|null $model
 * @property string|null $serial
 * @property string|null $location
 * @property string|null $holder_id
 * @property string $status
 * @property Carbon|null $bought_on
 * @property int|null $cost_minor
 * @property Carbon|null $warranty_until
 * @property string|null $meter_unit
 * @property int|null $meter_reading
 * @property Carbon|null $meter_read_at
 * @property string|null $notes
 * @property string|null $registration
 * @property string|null $vin
 * @property int|null $year
 * @property Carbon|null $disc_expires_on
 * @property Carbon|null $roadworthy_expires_on
 * @property Carbon|null $insurance_expires_on
 * @property string|null $insurer
 * @property list<string> $papers_done
 * @property string|null $created_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class Asset extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const KINDS = ['equipment', 'vehicle', 'tool', 'it'];

    public const STATUSES = ['in_use', 'in_repair', 'spare', 'retired'];

    protected $table = 'assets';

    protected $fillable = ['company_id', 'tag', 'name', 'kind', 'category', 'make', 'model', 'serial', 'location', 'holder_id', 'status', 'bought_on', 'cost_minor',
        'warranty_until', 'meter_unit', 'meter_reading', 'meter_read_at', 'notes', 'created_by',
        'registration', 'vin', 'year', 'disc_expires_on', 'roadworthy_expires_on', 'insurance_expires_on', 'insurer', 'papers_done'];

    protected function casts(): array
    {
        return ['bought_on' => 'date', 'warranty_until' => 'date', 'cost_minor' => 'integer', 'meter_reading' => 'integer', 'meter_read_at' => 'datetime',
            'year' => 'integer', 'disc_expires_on' => 'date', 'roadworthy_expires_on' => 'date', 'insurance_expires_on' => 'date', 'papers_done' => 'array'];
    }
}
