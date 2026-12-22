<?php

declare(strict_types=1);

namespace App\Modules\Work\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Scheduler bookkeeping only (ids and times, no RLS), like approval checks.
 *
 * @property string $recurring_job_id
 * @property string $group_id
 * @property Carbon $run_at
 */
final class RecurringDue extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $table = 'work_recurring_due';

    protected $primaryKey = 'recurring_job_id';

    protected $keyType = 'string';

    protected $fillable = ['recurring_job_id', 'group_id', 'run_at'];

    protected function casts(): array
    {
        return ['run_at' => 'datetime'];
    }
}
