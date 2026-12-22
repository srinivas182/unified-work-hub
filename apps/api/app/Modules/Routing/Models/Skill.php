<?php

declare(strict_types=1);

namespace App\Modules\Routing\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $user_id
 * @property string $skill
 */
final class Skill extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const UPDATED_AT = null;

    protected bool $companyScoped = true;

    protected $table = 'routing_skills';

    protected $fillable = ['company_id', 'user_id', 'skill'];
}
