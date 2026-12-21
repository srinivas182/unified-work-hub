<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A person's role in one company, or at group level when company_id is null.
 * `role` is a system role key (RoleCatalogue), or `custom` with `role_id`
 * pointing at a custom Role (ADR-0020). Status `pending` waits for an admin's
 * approval (invite links).
 *
 * @property string $id
 * @property string $group_id
 * @property string|null $company_id
 * @property string $user_id
 * @property string $role
 * @property string|null $role_id
 * @property string $status
 * @property string|null $approved_by
 * @property Carbon|null $created_at
 * @property Carbon|null $expires_at
 */
final class Membership extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const ROLE_GROUP_OWNER = 'group_owner';

    public const ROLE_GROUP_ADMIN = 'group_admin';

    public const ROLE_COMPANY_ADMIN = 'company_admin';

    public const ROLE_STAFF = 'staff';

    public const ROLE_CUSTOM = 'custom';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_PENDING = 'pending';

    protected $fillable = ['company_id', 'user_id', 'role', 'role_id', 'status', 'expires_at', 'approved_by'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }

    /** @param Builder<Membership> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', self::STATUS_ACTIVE)
            ->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    /** @return BelongsTo<Role, $this> */
    public function customRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isGroupLevel(): bool
    {
        return $this->company_id === null;
    }
}
