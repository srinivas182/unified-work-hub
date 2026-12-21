<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A phone's Expo push token. Belongs to a person (like their account, not a
 * workspace); removed when the person signs out on that phone or Expo says
 * the app was uninstalled.
 *
 * @property string $id
 * @property string $user_id
 * @property string $token
 * @property string $platform
 * @property Carbon|null $last_used_at
 */
final class PushToken extends Model
{
    use HasUuids;

    protected $fillable = ['user_id', 'token', 'platform', 'last_used_at'];

    protected function casts(): array
    {
        return ['last_used_at' => 'datetime'];
    }
}
