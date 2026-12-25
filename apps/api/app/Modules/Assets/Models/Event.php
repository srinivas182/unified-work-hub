<?php

declare(strict_types=1);

namespace App\Modules\Assets\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Something that happened to an asset: a service, repair, inspection, reading or fault (Sprint 41A).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $asset_id
 * @property string $kind
 * @property Carbon $happened_on
 * @property int|null $meter
 * @property int|null $cost_minor
 * @property string|null $plan_id
 * @property string|null $job_id
 * @property string|null $note
 * @property string|null $by_user
 * @property Carbon $created_at
 */
final class Event extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'asset_events';

    protected $fillable = ['company_id', 'asset_id', 'kind', 'happened_on', 'meter', 'cost_minor', 'plan_id', 'job_id', 'note', 'by_user'];

    protected function casts(): array
    {
        return ['happened_on' => 'date', 'meter' => 'integer', 'cost_minor' => 'integer'];
    }
}
