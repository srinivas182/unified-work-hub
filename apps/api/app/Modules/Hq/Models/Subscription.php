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
 */
final class Subscription extends Model
{
    use HasUuids;

    protected $table = 'hq_subscriptions';

    protected $fillable = ['group_id', 'package_id', 'seats', 'status', 'trial_ends_on'];

    protected function casts(): array
    {
        return ['seats' => 'integer', 'trial_ends_on' => 'date'];
    }

    /** @return BelongsTo<Package, $this> */
    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }
}
