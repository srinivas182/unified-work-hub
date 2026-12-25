<?php

declare(strict_types=1);

namespace App\Modules\Drives\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A Drive file attached to a job: a link and its details, never its contents (Sprint 45C).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $job_id
 * @property string $provider
 * @property string $file_id
 * @property string $name
 * @property string|null $mime
 * @property int|null $size
 * @property string $web_url
 * @property string $added_by
 * @property Carbon $created_at
 */
final class DriveLink extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $fillable = ['company_id', 'job_id', 'provider', 'file_id', 'name', 'mime', 'size', 'web_url', 'added_by'];

    protected function casts(): array
    {
        return ['size' => 'integer'];
    }
}
