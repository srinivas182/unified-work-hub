<?php

declare(strict_types=1);

namespace App\Modules\Assets\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A maintenance plan: every so many months and/or kilometres or hours (Sprint 41A).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $asset_id
 * @property string $name
 * @property int|null $every_months
 * @property int|null $every_meter
 * @property Carbon|null $last_done_on
 * @property int|null $last_done_meter
 * @property Carbon|null $next_due_on
 * @property int|null $next_due_meter
 * @property int $lead_days
 * @property int|null $lead_meter
 * @property bool $make_job
 * @property string|null $owner_id
 * @property string|null $checklist
 * @property string|null $job_id
 * @property string|null $made_for
 * @property bool $active
 */
final class Plan extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'asset_plans';

    protected $fillable = ['company_id', 'asset_id', 'name', 'every_months', 'every_meter', 'last_done_on', 'last_done_meter', 'next_due_on', 'next_due_meter',
        'lead_days', 'lead_meter', 'make_job', 'owner_id', 'checklist', 'job_id', 'made_for', 'active'];

    protected function casts(): array
    {
        return ['every_months' => 'integer', 'every_meter' => 'integer', 'last_done_on' => 'date', 'last_done_meter' => 'integer', 'next_due_on' => 'date',
            'next_due_meter' => 'integer', 'lead_days' => 'integer', 'lead_meter' => 'integer', 'make_job' => 'boolean', 'active' => 'boolean'];
    }
}
