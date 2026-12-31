<?php

declare(strict_types=1);

namespace App\Modules\Hq\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An add-on a customer has (Sprint 57H). `ends_on` is set when they remove it: it stays until then.
 *
 * @property string $id
 * @property string $group_id
 * @property string $addon_id
 * @property int $quantity
 * @property Carbon $started_on
 * @property Carbon|null $ends_on
 * @property-read Addon|null $addon
 */
final class SubscriptionAddon extends Model
{
    use HasUuids;

    protected $table = 'hq_subscription_addons';

    protected $fillable = ['group_id', 'addon_id', 'quantity', 'started_on', 'ends_on'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'started_on' => 'date', 'ends_on' => 'date'];
    }

    /** @return BelongsTo<Addon, $this> */
    public function addon(): BelongsTo
    {
        return $this->belongsTo(Addon::class);
    }
}
