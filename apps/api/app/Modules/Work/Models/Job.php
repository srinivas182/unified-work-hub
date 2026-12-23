<?php

declare(strict_types=1);

namespace App\Modules\Work\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Any unit of work: request, task, ticket, project, work order. One owner, a
 * deadline and a status (ADR-0022). Guests see only jobs shared with them.
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $job_type_id
 * @property int $number
 * @property string $reference
 * @property string $title
 * @property string|null $description
 * @property string $status
 * @property string $status_category
 * @property string $priority
 * @property string|null $owner_id
 * @property string|null $client_id
 * @property string|null $created_by
 * @property Carbon|null $starts_at
 * @property Carbon|null $due_at
 * @property Carbon|null $closed_at
 * @property Carbon|null $last_activity_at
 * @property array<string, mixed> $custom_fields
 * @property string|null $source_module
 * @property string|null $source_id
 * @property string|null $source_label
 * @property Carbon|null $archived_at
 * @property string|null $parent_id
 * @property bool $milestone
 * @property array{saved_at: string, by: string, jobs: array<string, array{starts_at: string|null, due_at: string|null}>}|null $baseline
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property int|null $tasks_count Loaded with withTaskCounts()
 * @property int|null $tasks_done_count Loaded with withTaskCounts()
 */
final class Job extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const PRIORITIES = ['low', 'normal', 'high', 'urgent'];

    protected bool $companyScoped = true;

    protected string $guestGrantColumn = 'id';

    protected $table = 'work_jobs';

    protected $fillable = [
        'company_id', 'job_type_id', 'number', 'reference', 'title', 'description', 'status', 'status_category',
        'priority', 'owner_id', 'client_id', 'created_by', 'starts_at', 'due_at', 'closed_at', 'last_activity_at', 'custom_fields',
        'parent_id', 'milestone', 'baseline',
    ];

    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'starts_at' => 'datetime',
            'due_at' => 'datetime',
            'closed_at' => 'datetime',
            'last_activity_at' => 'datetime',
            'archived_at' => 'datetime',
            'custom_fields' => 'array',
            'milestone' => 'boolean',
            'baseline' => 'array',
        ];
    }

    /** @param Builder<Job> $query */
    public function scopeCurrent(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /** @return BelongsTo<JobType, $this> */
    public function type(): BelongsTo
    {
        return $this->belongsTo(JobType::class, 'job_type_id');
    }

    /** @return HasMany<JobWatcher, $this> */
    public function watchers(): HasMany
    {
        return $this->hasMany(JobWatcher::class);
    }

    /** @return HasMany<JobTask, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(JobTask::class);
    }

    /**
     * Adds how many tasks a job has and how many are done (one query for a whole list).
     *
     * @param  Builder<Job>  $query
     * @return Builder<Job>
     */
    public static function withTaskCounts(Builder $query): Builder
    {
        return $query->withCount(['tasks', 'tasks as tasks_done_count' => fn (Builder $q) => $q->whereNotNull('done_at')]);
    }

    public function isOpen(): bool
    {
        return in_array($this->status_category, ['open', 'active'], true);
    }
}
