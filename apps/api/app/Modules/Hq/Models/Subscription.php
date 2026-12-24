<?php

declare(strict_types=1);

namespace App\Modules\Hq\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Which package a customer has, and how many paid seats. Guests are free.
 *
 * @property string $id
 * @property string $group_id
 * @property string $package_id
 * @property int $seats
 * @property string $status
 * @property Carbon|null $trial_ends_on
 * @property Carbon|null $period_start
 * @property Carbon|null $next_charge_on
 * @property string|null $pending_package_id
 * @property int|null $pending_seats
 * @property bool $cancel_at_period_end
 * @property Carbon|null $past_due_since
 */
final class Subscription extends Model
{
    use HasUuids;

    protected $table = 'hq_subscriptions';

    protected $fillable = ['group_id', 'package_id', 'seats', 'status', 'trial_ends_on', 'period_start', 'next_charge_on', 'pending_package_id', 'pending_seats', 'cancel_at_period_end', 'past_due_since'];

    protected function casts(): array
    {
        return ['seats' => 'integer', 'trial_ends_on' => 'date', 'period_start' => 'date', 'next_charge_on' => 'date', 'pending_seats' => 'integer',
            'cancel_at_period_end' => 'boolean', 'past_due_since' => 'date'];
    }

    /** @return BelongsTo<Package, $this> */
    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }
}
