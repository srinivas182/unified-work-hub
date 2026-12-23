<?php

declare(strict_types=1);

namespace App\Modules\Property\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A tenant's lease on a unit (Sprint 28A).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $unit_id
 * @property string $tenant_name
 * @property string|null $tenant_phone
 * @property string|null $tenant_email
 * @property Carbon $starts_on
 * @property Carbon $ends_on
 * @property int $rent_minor
 * @property int $deposit_minor
 * @property int $escalation_bp
 * @property string $status
 * @property list<string> $reminded
 * @property Carbon|null $ended_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class Lease extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected $table = 'property_leases';

    protected $fillable = ['company_id', 'unit_id', 'tenant_name', 'tenant_phone', 'tenant_email', 'starts_on', 'ends_on', 'rent_minor', 'deposit_minor', 'escalation_bp', 'status', 'reminded', 'ended_at'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'rent_minor' => 'integer', 'deposit_minor' => 'integer', 'escalation_bp' => 'integer', 'reminded' => 'array', 'ended_at' => 'datetime'];
    }
}
