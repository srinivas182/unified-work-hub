<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A browser or phone a person has signed in from. Stores a hash of a random
 * device id, never an IP address (POPIA: minimum personal data).
 *
 * @property string $id
 * @property string $user_id
 * @property string $device_hash
 * @property string $label
 * @property Carbon $last_seen_at
 */
final class KnownDevice extends Model
{
    use HasUuids;

    protected $fillable = ['user_id', 'device_hash', 'label', 'last_seen_at'];

    protected function casts(): array
    {
        return ['last_seen_at' => 'datetime'];
    }
}
