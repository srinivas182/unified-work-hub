<?php

declare(strict_types=1);

namespace App\Modules\Work\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A comment on a job. "internal" comments are notes for the team only.
 *
 * @property string $id
 * @property string $company_id
 * @property string $job_id
 * @property string|null $author_id
 * @property string|null $author_name
 * @property string $body
 * @property string $visibility
 * @property string|null $client_ref
 * @property Carbon|null $edited_at
 * @property Carbon|null $deleted_at
 * @property Carbon|null $created_at
 */
final class JobComment extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected string $guestGrantColumn = 'job_id';

    protected $table = 'work_job_comments';

    protected $fillable = ['company_id', 'job_id', 'author_id', 'author_name', 'body', 'visibility', 'client_ref'];

    protected function casts(): array
    {
        return ['edited_at' => 'datetime', 'deleted_at' => 'datetime'];
    }
}
