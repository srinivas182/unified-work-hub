<?php

declare(strict_types=1);

namespace App\Modules\Devices\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A client's support contract (Sprint 28C).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $client_id
 * @property string $plan
 * @property int $monthly_minutes
 * @property int|null $respond_minutes
 * @property int|null $resolve_minutes
 * @property bool $after_hours
 * @property int $monthly_fee_minor
 * @property Carbon $starts_on
 * @property Carbon|null $ends_on
 * @property int|null $visit_every_months
 * @property Carbon|null $next_visit_on
 * @property string|null $visit_owner_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class Contract extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected $table = 'devices_contracts';

    protected $fillable = ['company_id', 'client_id', 'plan', 'monthly_minutes', 'respond_minutes', 'resolve_minutes', 'after_hours', 'monthly_fee_minor', 'starts_on', 'ends_on', 'visit_every_months', 'next_visit_on', 'visit_owner_id'];

    protected function casts(): array
    {
        return ['monthly_minutes' => 'integer', 'respond_minutes' => 'integer', 'resolve_minutes' => 'integer', 'after_hours' => 'boolean', 'monthly_fee_minor' => 'integer', 'starts_on' => 'date', 'ends_on' => 'date', 'visit_every_months' => 'integer', 'next_visit_on' => 'date'];
    }
}
