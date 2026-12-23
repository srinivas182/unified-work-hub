<?php

declare(strict_types=1);

namespace App\Modules\Site\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Something to put right before handover (Sprint 27B).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $job_id
 * @property int $number
 * @property string $title
 * @property string|null $location
 * @property string|null $assignee_id
 * @property string $status
 * @property string|null $before_path
 * @property string|null $after_path
 * @property Carbon|null $fixed_at
 * @property string|null $fixed_by
 * @property string $created_by
 */
final class Snag extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected $table = 'site_snags';

    protected $fillable = ['company_id', 'job_id', 'number', 'title', 'location', 'assignee_id', 'status', 'before_path', 'after_path', 'fixed_at', 'fixed_by', 'created_by'];

    protected function casts(): array
    {
        return ['number' => 'integer', 'fixed_at' => 'datetime'];
    }
}
