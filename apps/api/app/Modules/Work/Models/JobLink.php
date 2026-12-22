<?php

declare(strict_types=1);

namespace App\Modules\Work\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A link between two jobs in (usually) different companies of the group.
 *
 * @property string $id
 * @property string $group_id
 * @property string $kind
 * @property string $from_job_id
 * @property string $from_company_id
 * @property string $to_job_id
 * @property string $to_company_id
 * @property string|null $created_by
 * @property Carbon|null $created_at
 */
final class JobLink extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const SPLIT = 'split';

    public const WORK_ORDER = 'work_order';

    public const UPDATED_AT = null;

    protected $table = 'work_job_links';

    protected $fillable = ['kind', 'from_job_id', 'from_company_id', 'to_job_id', 'to_company_id', 'created_by'];
}
