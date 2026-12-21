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
 * Roles become full permission sets in Sprint 5.
 *
 * @property string $id
 * @property string $group_id
 * @property string|null $company_id
 * @property string $user_id
 * @property string $role
 * @property string $status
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

    /** Roles that may invite people in Sprint 3 (permissions replace this in Sprint 5). */
    public const CAN_INVITE = [self::ROLE_GROUP_OWNER, self::ROLE_GROUP_ADMIN, self::ROLE_COMPANY_ADMIN];

    /** Roles that may be given through an invitation. */
    public const INVITABLE = [self::ROLE_GROUP_ADMIN, self::ROLE_COMPANY_ADMIN, self::ROLE_STAFF];

    public const GROUP_LEVEL = [self::ROLE_GROUP_OWNER, self::ROLE_GROUP_ADMIN];

    protected $fillable = ['company_id', 'user_id', 'role', 'status', 'expires_at'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }

    /** @param Builder<Membership> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', 'active')
            ->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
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
