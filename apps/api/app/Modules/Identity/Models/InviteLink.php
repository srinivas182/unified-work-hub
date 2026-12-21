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
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $role
 * @property string|null $role_id
 * @property string $token_hash
 * @property string $created_by
 * @property string|null $allowed_domain
 * @property bool $auto_approve
 * @property int|null $max_uses
 * @property int $uses
 * @property Carbon $expires_at
 * @property Carbon|null $revoked_at
 * @property Carbon|null $created_at
 */
final class InviteLink extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected $fillable = ['company_id', 'role', 'role_id', 'token_hash', 'created_by', 'allowed_domain', 'auto_approve', 'max_uses', 'expires_at'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'revoked_at' => 'datetime', 'max_uses' => 'integer', 'uses' => 'integer', 'auto_approve' => 'boolean'];
    }

    /** @param Builder<InviteLink> $query */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('revoked_at')->where('expires_at', '>', now())
            ->where(fn (Builder $q) => $q->whereNull('max_uses')->orWhereColumn('uses', '<', 'max_uses'));
    }

    public function status(): string
    {
        return match (true) {
            $this->revoked_at !== null => 'off',
            $this->expires_at->isPast() => 'expired',
            $this->max_uses !== null && $this->uses >= $this->max_uses => 'used_up',
            default => 'open',
        };
    }

    /** @return BelongsTo<Role, $this> */
    public function customRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
