<?php

declare(strict_types=1);

namespace App\Modules\Targets\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * When the scheduler should next look at a clock (ids and times only, no RLS).
 *
 * @property string $clock_id
 * @property string $group_id
 * @property Carbon $check_at
 */
final class Check extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $table = 'target_checks';

    protected $primaryKey = 'clock_id';

    protected $keyType = 'string';

    protected $fillable = ['clock_id', 'group_id', 'check_at'];

    protected function casts(): array
    {
        return ['check_at' => 'datetime'];
    }
}
