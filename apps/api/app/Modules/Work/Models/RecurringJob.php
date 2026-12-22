<?php

declare(strict_types=1);

namespace App\Modules\Work\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A job made again on a schedule (Sprint 20G).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $title
 * @property string|null $description
 * @property string|null $job_type_id
 * @property string $priority
 * @property string|null $owner_id
 * @property string|null $template_id
 * @property int $every
 * @property string $unit
 * @property int|null $due_after_days
 * @property Carbon $next_run_at
 * @property bool $active
 * @property string|null $last_job_id
 * @property Carbon|null $last_run_at
 * @property string|null $created_by
 */
final class RecurringJob extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const UNITS = ['day', 'week', 'month'];

    protected $table = 'work_recurring_jobs';

    protected $fillable = ['company_id', 'title', 'description', 'job_type_id', 'priority', 'owner_id', 'template_id', 'every', 'unit',
        'due_after_days', 'next_run_at', 'active', 'last_job_id', 'last_run_at', 'created_by'];

    protected function casts(): array
    {
        return ['next_run_at' => 'datetime', 'last_run_at' => 'datetime', 'active' => 'boolean', 'every' => 'integer', 'due_after_days' => 'integer'];
    }

    /** When it runs after `$from`. */
    public function following(Carbon $from): Carbon
    {
        return match ($this->unit) {
            'day' => $from->copy()->addDays($this->every),
            'week' => $from->copy()->addWeeks($this->every),
            default => $from->copy()->addMonthsNoOverflow($this->every),
        };
    }
}
