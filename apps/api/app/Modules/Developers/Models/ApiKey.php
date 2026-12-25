<?php

declare(strict_types=1);

namespace App\Modules\Developers\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An API key for one company (Sprint 45B, ADR-0128). Only a hash is kept.
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $name
 * @property list<string> $scopes
 * @property list<string> $allowed_ips
 * @property string $key_prefix
 * @property string $key_hash
 * @property string $created_by
 * @property Carbon|null $last_used_at
 * @property Carbon|null $expires_at
 * @property Carbon|null $revoked_at
 * @property Carbon $created_at
 */
final class ApiKey extends Model
{
    use BelongsToTenant;
    use HasUuids;

    /** @var array<string, mixed> */
    protected $attributes = ['scopes' => '[]', 'allowed_ips' => '[]'];

    protected $fillable = ['company_id', 'name', 'scopes', 'allowed_ips', 'key_prefix', 'key_hash', 'created_by', 'last_used_at', 'expires_at', 'revoked_at'];

    protected $hidden = ['key_hash'];

    protected function casts(): array
    {
        return ['scopes' => 'array', 'allowed_ips' => 'array', 'last_used_at' => 'datetime', 'expires_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function usable(): bool
    {
        return $this->revoked_at === null && ($this->expires_at === null || $this->expires_at->isFuture());
    }
}
