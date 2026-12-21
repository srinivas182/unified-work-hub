<?php

declare(strict_types=1);

namespace App\Modules\Work\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One line in a job's history ("Thandi moved it to In progress").
 *
 * @property string $id
 * @property string $company_id
 * @property string $job_id
 * @property string|null $actor_id
 * @property string|null $actor_name
 * @property string $type
 * @property array<string, mixed> $data
 * @property string $visibility
 * @property Carbon $occurred_at
 */
final class JobActivity extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public $timestamps = false;

    protected bool $companyScoped = true;

    protected string $guestGrantColumn = 'job_id';

    protected $table = 'work_job_activities';

    protected $fillable = ['company_id', 'job_id', 'actor_id', 'actor_name', 'type', 'data', 'visibility', 'occurred_at'];

    protected function casts(): array
    {
        return ['data' => 'array', 'occurred_at' => 'datetime'];
    }
}
