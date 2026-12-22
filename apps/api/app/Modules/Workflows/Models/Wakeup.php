<?php

declare(strict_types=1);

namespace App\Modules\Workflows\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * When a waiting run should wake (ids and times only, no RLS).
 *
 * @property string $run_id
 * @property string $group_id
 * @property Carbon $wake_at
 */
final class Wakeup extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $table = 'wf_wakeups';

    protected $primaryKey = 'run_id';

    protected $keyType = 'string';

    protected $fillable = ['run_id', 'group_id', 'wake_at'];

    protected function casts(): array
    {
        return ['wake_at' => 'datetime'];
    }
}
