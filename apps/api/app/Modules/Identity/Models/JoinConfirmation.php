<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A "confirm your email" step for someone who asked to join with a
 * domain-limited, auto-approving invite link. Only the token's hash is kept.
 *
 * @property string $id
 * @property string $company_id
 * @property string $membership_id
 * @property string $user_id
 * @property string $invite_link_id
 * @property string $email
 * @property string $token_hash
 * @property Carbon $expires_at
 * @property Carbon|null $used_at
 */
final class JoinConfirmation extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected $fillable = ['company_id', 'membership_id', 'user_id', 'invite_link_id', 'email', 'token_hash', 'expires_at', 'used_at'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'used_at' => 'datetime'];
    }
}
