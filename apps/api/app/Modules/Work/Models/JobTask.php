<?php

declare(strict_types=1);

namespace App\Modules\Work\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A task inside a job: one line of its checklist (Sprint 20B).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $job_id
 * @property string $title
 * @property string|null $owner_id
 * @property Carbon|null $due_at
 * @property int $position
 * @property Carbon|null $done_at
 * @property string|null $done_by
 * @property string|null $created_by
 * @property string|null $source_module
 * @property string|null $source_id
 * @property bool $for_subject
 * @property Carbon|null $created_at
 * @property-read Job|null $job
 */
final class JobTask extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected string $guestGrantColumn = 'job_id';

    protected $table = 'work_job_tasks';

    protected $fillable = ['company_id', 'job_id', 'title', 'owner_id', 'due_at', 'position', 'done_at', 'done_by', 'created_by', 'source_module', 'source_id', 'for_subject'];

    protected function casts(): array
    {
        return ['for_subject' => 'boolean', 'due_at' => 'datetime', 'done_at' => 'datetime', 'position' => 'integer'];
    }

    /** @return BelongsTo<Job, $this> */
    public function job(): BelongsTo
    {
        return $this->belongsTo(Job::class);
    }

    public function isDone(): bool
    {
        return $this->done_at !== null;
    }
}
