<?php

declare(strict_types=1);

namespace App\Modules\Site\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A safety inspection done on site (Sprint 27B).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $job_id
 * @property string $checklist
 * @property list<array{item: string, result: string, note: string|null, job_id: string|null}> $results
 * @property int $failed
 * @property string $done_by
 * @property Carbon $created_at
 */
final class Inspection extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected $table = 'site_inspections';

    protected $fillable = ['company_id', 'job_id', 'checklist', 'results', 'failed', 'done_by'];

    protected function casts(): array
    {
        return ['results' => 'array', 'failed' => 'integer', 'created_at' => 'datetime'];
    }
}
