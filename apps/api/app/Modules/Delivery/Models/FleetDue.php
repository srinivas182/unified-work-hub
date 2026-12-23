<?php

declare(strict_types=1);

namespace App\Modules\Delivery\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Scheduler bookkeeping only (ids and days, no RLS): the next day a vehicle or
 * a driver's papers need a reminder (Sprint 28B-2).
 *
 * @property string $item_id
 * @property string $group_id
 * @property string $remind_on
 */
final class FleetDue extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $table = 'delivery_fleet_due';

    protected $primaryKey = 'item_id';

    protected $keyType = 'string';

    protected $fillable = ['item_id', 'group_id', 'remind_on'];
}
