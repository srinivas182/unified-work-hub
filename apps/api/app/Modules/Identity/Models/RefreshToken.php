<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Single-use mobile refresh token (ADR-0014). Only the SHA-256 hash is stored.
 *
 * @property string $id
 * @property string $user_id
 * @property string $group_id
 * @property string $family_id
 * @property string $token_hash
 * @property int|null $access_token_id
 * @property string $device_name
 * @property Carbon $expires_at
 * @property Carbon|null $used_at
 * @property Carbon|null $revoked_at
 * @property Carbon|null $created_at
 */
final class RefreshToken extends Model
{
    use HasUuids;

    protected $fillable = ['user_id', 'group_id', 'family_id', 'token_hash', 'access_token_id', 'device_name', 'expires_at'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'used_at' => 'datetime', 'revoked_at' => 'datetime', 'access_token_id' => 'integer'];
    }
}
