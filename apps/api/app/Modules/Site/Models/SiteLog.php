<?php

declare(strict_types=1);

namespace App\Modules\Site\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One day on site (Sprint 27B).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $job_id
 * @property Carbon $log_date
 * @property string|null $weather
 * @property int|null $temp_c
 * @property list<array{user_id: string, name: string, minutes: int}> $crew
 * @property string|null $deliveries
 * @property string|null $work_done
 * @property string|null $issues
 * @property list<string> $photos
 * @property string|null $client_ref
 * @property string $created_by
 * @property Carbon $created_at
 */
final class SiteLog extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected $table = 'site_logs';

    protected $fillable = ['company_id', 'job_id', 'log_date', 'weather', 'temp_c', 'crew', 'deliveries', 'work_done', 'issues', 'photos', 'client_ref', 'created_by'];

    protected function casts(): array
    {
        return ['log_date' => 'date', 'temp_c' => 'integer', 'crew' => 'array', 'photos' => 'array', 'created_at' => 'datetime'];
    }
}
