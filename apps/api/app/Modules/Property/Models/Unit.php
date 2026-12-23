<?php

declare(strict_types=1);

namespace App\Modules\Property\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A rental unit and its owner (Sprint 28A).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string|null $building
 * @property string $label
 * @property string|null $address
 * @property string|null $owner_name
 * @property string|null $owner_phone
 * @property string|null $owner_email
 * @property int $approval_limit_minor
 * @property Carbon|null $archived_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class Unit extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected $table = 'property_units';

    protected $fillable = ['company_id', 'building', 'label', 'address', 'owner_name', 'owner_phone', 'owner_email', 'approval_limit_minor', 'archived_at'];

    protected function casts(): array
    {
        return ['approval_limit_minor' => 'integer', 'archived_at' => 'datetime'];
    }
}
