<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Single-use code that signs a person in on their new web address right after
 * sign-up, so they don't sign in twice.
 *
 * @property string $id
 * @property string $user_id
 * @property string $group_id
 * @property string $token_hash
 * @property Carbon $expires_at
 * @property Carbon|null $used_at
 * @property bool $two_factor_passed
 */
final class SignInHandoff extends Model
{
    use HasUuids;

    protected $fillable = ['user_id', 'group_id', 'token_hash', 'expires_at', 'two_factor_passed'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'used_at' => 'datetime', 'two_factor_passed' => 'boolean'];
    }
}
