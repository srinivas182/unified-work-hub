<?php

declare(strict_types=1);

namespace App\Modules\Workflows\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $workflow_id
 * @property string $version_id
 * @property string $job_id
 * @property string $status
 * @property string|null $current_step
 * @property string|null $waiting_kind
 * @property string|null $waiting_ref
 * @property array<string, mixed> $context
 * @property string|null $started_by
 * @property string|null $error
 * @property Carbon|null $finished_at
 * @property Carbon $created_at
 */
final class Run extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected $table = 'wf_runs';

    protected $fillable = ['company_id', 'workflow_id', 'version_id', 'job_id', 'status', 'current_step', 'waiting_kind', 'waiting_ref', 'context', 'started_by', 'error', 'finished_at'];

    /** @return HasMany<RunStep, $this> */
    public function steps(): HasMany
    {
        return $this->hasMany(RunStep::class, 'run_id')->orderBy('id');
    }

    protected function casts(): array
    {
        return ['context' => 'array', 'finished_at' => 'datetime'];
    }
}
