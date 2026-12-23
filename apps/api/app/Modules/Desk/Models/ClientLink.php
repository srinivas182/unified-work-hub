<?php

declare(strict_types=1);

namespace App\Modules\Desk\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A private link for one requester to follow their tickets with a company (no password).
 *
 * @property string $id
 * @property string $company_id
 * @property string $token_hash
 * @property string|null $email
 * @property string|null $phone
 * @property Carbon $expires_at
 * @property Carbon|null $last_used_at
 */
final class ClientLink extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public $timestamps = false;

    protected bool $companyScoped = true;

    protected $table = 'desk_client_links';

    protected $fillable = ['company_id', 'token_hash', 'email', 'phone', 'expires_at', 'last_used_at', 'created_at'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'last_used_at' => 'datetime', 'created_at' => 'datetime'];
    }
}
