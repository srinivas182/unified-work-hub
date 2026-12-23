<?php

declare(strict_types=1);

namespace App\Modules\Work\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A job that can't start until another finishes (plus a lag in days) (Sprint 24A).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $job_id
 * @property string $depends_on_id
 * @property int $lag_days
 * @property string|null $created_by
 * @property Carbon $created_at
 */
final class JobDependency extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public $timestamps = false;

    protected bool $companyScoped = true;

    protected $table = 'work_job_dependencies';

    protected $fillable = ['company_id', 'job_id', 'depends_on_id', 'lag_days', 'created_by', 'created_at'];

    protected function casts(): array
    {
        return ['lag_days' => 'integer', 'created_at' => 'datetime'];
    }
}
