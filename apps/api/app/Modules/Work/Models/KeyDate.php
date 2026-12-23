<?php

declare(strict_types=1);

namespace App\Modules\Work\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A date that mustn't be missed on a job (Sprint 27A, ADR-0067).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $job_id
 * @property string $label
 * @property string $kind
 * @property Carbon $due_on
 * @property list<int> $remind_days
 * @property list<int> $reminded
 * @property Carbon|null $done_at
 * @property string|null $done_by
 * @property string $created_by
 * @property-read Job|null $job
 */
final class KeyDate extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const KINDS = ['sars', 'prescription', 'court', 'filing', 'other'];

    protected bool $companyScoped = true;

    protected $table = 'work_key_dates';

    protected $fillable = ['company_id', 'job_id', 'label', 'kind', 'due_on', 'remind_days', 'reminded', 'done_at', 'done_by', 'created_by'];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'remind_days' => 'array', 'reminded' => 'array', 'done_at' => 'datetime'];
    }

    /** @return BelongsTo<Job, $this> */
    public function job(): BelongsTo
    {
        return $this->belongsTo(Job::class);
    }
}
