<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Models;

use App\Support\Security\TenantEncrypted;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A bank feed for one bank account (Sprint 33C). The refresh token is encrypted at rest.
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $bank_account_id
 * @property string $provider
 * @property string $refresh_token
 * @property string|null $external_account_id
 * @property string $status connected|reconnect
 * @property Carbon|null $last_synced_at
 * @property string|null $last_error
 * @property string|null $connected_by
 */
final class BankFeed extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'acc_bank_feeds';

    protected $fillable = ['company_id', 'bank_account_id', 'provider', 'refresh_token', 'external_account_id', 'status', 'last_synced_at', 'last_error', 'connected_by'];

    protected $hidden = ['refresh_token'];

    protected function casts(): array
    {
        return ['refresh_token' => TenantEncrypted::class, 'last_synced_at' => 'datetime'];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }
}
