<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A deal on the sales board (Sprint 21C). Money in minor units.
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $stage_id
 * @property string|null $client_id
 * @property string $title
 * @property int $value_minor
 * @property string $currency
 * @property string|null $owner_id
 * @property Carbon|null $expected_close_on
 * @property string $status open | won | lost
 * @property string|null $lost_reason
 * @property string|null $source_module
 * @property string|null $source_id
 * @property Carbon $stage_entered_at
 * @property Carbon $last_activity_at
 * @property Carbon|null $reminded_at
 * @property Carbon|null $closed_at
 * @property int $position
 * @property string|null $created_by
 * @property Carbon|null $created_at
 * @property-read Stage|null $stage
 */
final class Deal extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected $table = 'sales_deals';

    protected $fillable = ['company_id', 'stage_id', 'client_id', 'title', 'value_minor', 'currency', 'owner_id', 'expected_close_on', 'status', 'lost_reason',
        'source_module', 'source_id', 'stage_entered_at', 'last_activity_at', 'reminded_at', 'closed_at', 'position', 'created_by'];

    protected function casts(): array
    {
        return ['value_minor' => 'integer', 'expected_close_on' => 'date', 'stage_entered_at' => 'datetime', 'last_activity_at' => 'datetime',
            'reminded_at' => 'datetime', 'closed_at' => 'datetime', 'position' => 'integer'];
    }

    /** @return BelongsTo<Stage, $this> */
    public function stage(): BelongsTo
    {
        return $this->belongsTo(Stage::class);
    }

    /** Days since anything happened, against the stage's limit. */
    public function isStuck(?Stage $stage = null, ?Carbon $now = null): bool
    {
        $stage ??= $this->stage;
        $limit = $stage?->stuck_after_days;

        return $this->status === 'open' && $limit !== null && $this->last_activity_at->lt(($now ?? Carbon::now())->subDays($limit));
    }
}
