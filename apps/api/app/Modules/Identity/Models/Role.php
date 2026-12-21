<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A custom role (ADR-0020). Built on a system role (`base`), which sets its
 * level and the most it may contain. Group-wide when company_id is null.
 *
 * @property string $id
 * @property string $group_id
 * @property string|null $company_id
 * @property string $name
 * @property string|null $description
 * @property string $base
 * @property list<string> $permissions
 * @property string|null $created_by
 */
final class Role extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected bool $groupWideRows = true;

    protected $fillable = ['company_id', 'name', 'description', 'base', 'permissions', 'created_by'];

    protected function casts(): array
    {
        return ['permissions' => 'array'];
    }

    /** @return HasMany<Membership, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }
}
