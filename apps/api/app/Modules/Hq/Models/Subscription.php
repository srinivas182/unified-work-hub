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
 * @property Carbon|null $cancelled_on Sprint 53I: when the package became cancelled (counts towards deleting the data).
 * @property Carbon|null $deletion_warned_on the first email: about 30 days before deleting
 * @property Carbon|null $deletion_final_on the last email: 7 days before
 * @property Carbon|null $data_deleted_at
 */
final class Subscription extends Model
{
    use HasUuids;

    protected $table = 'hq_subscriptions';

    protected $fillable = ['group_id', 'package_id', 'seats', 'status', 'trial_ends_on', 'period_start', 'next_charge_on', 'pending_package_id', 'pending_seats', 'cancel_at_period_end', 'past_due_since', 'cancelled_on', 'deletion_warned_on', 'deletion_final_on', 'data_deleted_at'];

    protected function casts(): array
    {
        return ['seats' => 'integer', 'trial_ends_on' => 'date', 'period_start' => 'date', 'next_charge_on' => 'date', 'pending_seats' => 'integer',
            'cancel_at_period_end' => 'boolean', 'past_due_since' => 'date', 'cancelled_on' => 'date', 'deletion_warned_on' => 'date', 'deletion_final_on' => 'date',
            'data_deleted_at' => 'datetime'];
    }

    /** @return BelongsTo<Package, $this> */
    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }
}
