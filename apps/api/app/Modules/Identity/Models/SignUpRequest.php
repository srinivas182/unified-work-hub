<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A sign-up waiting for its email address to be confirmed. Nothing else is
 * created until then. Expires after 24 hours.
 *
 * @property string $id
 * @property string $email
 * @property string $name
 * @property string $company_name
 * @property string|null $description
 * @property string|null $phone
 * @property string $password_hash
 * @property string $token_hash
 * @property string $code_hash
 * @property int $code_attempts
 * @property Carbon $expires_at
 * @property string|null $referral_code
 * @property Carbon|null $completed_at
 */
final class SignUpRequest extends Model
{
    use HasUuids;

    protected $fillable = ['email', 'name', 'company_name', 'description', 'phone', 'password_hash', 'token_hash', 'code_hash', 'expires_at', 'referral_code'];

    protected $hidden = ['password_hash', 'token_hash', 'code_hash'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'completed_at' => 'datetime', 'code_attempts' => 'integer'];
    }
}
