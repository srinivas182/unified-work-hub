<?php

declare(strict_types=1);

namespace App\Modules\Work\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $job_id
 * @property string|null $comment_id
 * @property string|null $uploaded_by
 * @property string $name
 * @property string $mime
 * @property int $size
 * @property string $path
 * @property string $visibility
 * @property Carbon|null $deleted_at
 * @property Carbon|null $created_at
 * @property-read Job|null $job
 */
final class JobAttachment extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected string $guestGrantColumn = 'job_id';

    protected $table = 'work_job_attachments';

    protected $fillable = ['company_id', 'job_id', 'comment_id', 'uploaded_by', 'name', 'mime', 'size', 'path', 'visibility'];

    protected $hidden = ['path'];

    /** @return BelongsTo<Job, $this> */
    public function job(): BelongsTo
    {
        return $this->belongsTo(Job::class);
    }

    protected function casts(): array
    {
        return ['size' => 'integer', 'deleted_at' => 'datetime'];
    }
}
