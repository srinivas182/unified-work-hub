<?php

declare(strict_types=1);

namespace App\Modules\Devices\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Scheduler bookkeeping only (ids and days, no RLS): the next day a device's
 * warranty or a contract's maintenance visit needs attention (Sprint 28C).
 *
 * @property string $item_id
 * @property string $group_id
 * @property string $remind_on
 */
final class Due extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $table = 'devices_due';

    protected $primaryKey = 'item_id';

    protected $keyType = 'string';

    protected $fillable = ['item_id', 'group_id', 'remind_on'];
}
