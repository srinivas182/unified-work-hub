<?php

declare(strict_types=1);

namespace App\Modules\Bookings\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * When a booking's reminder goes, across workspaces: ids and times only (Sprint 43A).
 *
 * @property string $item_id
 * @property string $group_id
 * @property Carbon $remind_at
 */
final class Due extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $table = 'bookings_due';

    protected $primaryKey = 'item_id';

    protected $keyType = 'string';

    protected $fillable = ['item_id', 'group_id', 'remind_at'];

    protected function casts(): array
    {
        return ['remind_at' => 'datetime'];
    }
}
