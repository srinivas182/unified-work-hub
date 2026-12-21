<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One record shared with one guest (ADR-0020), e.g. a job shared with a client.
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $user_id
 * @property string $resource_type
 * @property string $resource_id
 * @property string|null $granted_by
 * @property Carbon|null $expires_at
 */
final class AccessGrant extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected $fillable = ['company_id', 'user_id', 'resource_type', 'resource_id', 'granted_by', 'expires_at'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }

    /** @param Builder<AccessGrant> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }
}
