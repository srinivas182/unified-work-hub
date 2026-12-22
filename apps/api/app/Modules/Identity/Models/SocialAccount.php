<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A Google or Microsoft account a person signs in with (ADR-0039).
 * Person-owned, like a password; membership is checked on every sign-in.
 *
 * @property string $id
 * @property string $user_id
 * @property string $provider
 * @property string $subject
 * @property string|null $email
 * @property Carbon|null $last_used_at
 * @property Carbon $created_at
 */
final class SocialAccount extends Model
{
    use HasUuids;

    protected $fillable = ['user_id', 'provider', 'subject', 'email', 'last_used_at'];

    protected function casts(): array
    {
        return ['last_used_at' => 'datetime'];
    }
}
