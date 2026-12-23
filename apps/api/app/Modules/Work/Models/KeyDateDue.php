<?php

declare(strict_types=1);

namespace App\Modules\Work\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Scheduler bookkeeping only (ids and days, no RLS): the next day a key date
 * needs a reminder (Sprint 27A).
 *
 * @property string $key_date_id
 * @property string $group_id
 * @property Carbon $remind_on
 */
final class KeyDateDue extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $table = 'work_key_date_due';

    protected $primaryKey = 'key_date_id';

    protected $keyType = 'string';

    protected $fillable = ['key_date_id', 'group_id', 'remind_on'];

    protected function casts(): array
    {
        return ['remind_on' => 'date'];
    }
}
