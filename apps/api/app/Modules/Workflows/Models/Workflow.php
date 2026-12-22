<?php

declare(strict_types=1);

namespace App\Modules\Workflows\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $group_id
 * @property string|null $company_id
 * @property string $name
 * @property string|null $description
 * @property string $status
 * @property string|null $active_version_id
 * @property string|null $template_key
 * @property string|null $created_by
 * @property Carbon|null $updated_at
 */
final class Workflow extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected bool $groupWideRows = true;

    protected $table = 'wf_workflows';

    protected $fillable = ['company_id', 'name', 'description', 'status', 'active_version_id', 'template_key', 'created_by'];

    /** @return HasMany<Version, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(Version::class, 'workflow_id');
    }
}
