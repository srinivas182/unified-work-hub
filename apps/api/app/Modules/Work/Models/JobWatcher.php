<?php

declare(strict_types=1);

namespace App\Modules\Work\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $company_id
 * @property string $job_id
 * @property string $user_id
 */
final class JobWatcher extends Model
{
    use BelongsToTenant;

    protected bool $companyScoped = true;

    protected string $guestGrantColumn = 'job_id';

    protected $table = 'work_job_watchers';

    protected $fillable = ['company_id', 'job_id', 'user_id'];
}
