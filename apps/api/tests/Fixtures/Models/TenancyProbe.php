<?php

declare(strict_types=1);

namespace Tests\Fixtures\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $label
 */
final class TenancyProbe extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected $fillable = ['label', 'company_id'];
}
