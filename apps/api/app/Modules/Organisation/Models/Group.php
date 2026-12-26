<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Models;

use App\Support\Tenancy\TenantContextManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The tenant. Scoped to the current tenant context by its own id, in the
 * application and (via row-level security) in the database.
 *
 * @property string $id
 * @property string $name
 * @property string $slug
 * @property string $status
 * @property string|null $referral_code
 * @property string $cell
 * @property string $country_code
 * @property string $timezone
 * @property string $default_locale
 * @property string|null $move_state
 * @property string $stage
 */
final class Group extends Model
{
    public const STATUS_TRIAL = 'trial';

    public const STATUS_ACTIVE = 'active';

    /** Paused by HQ (ADR-0021): only public branding answers. */
    public const STATUS_SUSPENDED = 'suspended';

    /** Quarantined by HQ with two people's approval (Sprint 31C): read-only, sending held. */
    public const STATUS_QUARANTINED = 'quarantined';

    use HasUuids;

    protected $fillable = ['id', 'name', 'slug', 'status', 'cell', 'referral_code', 'country_code', 'timezone', 'default_locale'];

    protected static function booted(): void
    {
        self::addGlobalScope('tenant', static function (Builder $query): void {
            $groupId = app(TenantContextManager::class)->current()?->groupId;
            $groupId === null ? $query->whereRaw('1 = 0') : $query->whereKey($groupId);
        });
    }

    /** @return HasMany<Company, $this> */
    public function companies(): HasMany
    {
        return $this->hasMany(Company::class);
    }
}
