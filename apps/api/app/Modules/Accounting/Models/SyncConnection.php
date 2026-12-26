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
 * A company's link to another accounting system (Sprint 36A). The refresh token is encrypted at rest.
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $provider
 * @property string|null $tenant_id
 * @property string|null $tenant_name
 * @property string $refresh_token
 * @property string $status choose|setup|connected|reconnect
 * @property Carbon|null $start_on
 * @property bool $send
 * @property bool $bring
 * @property string|null $sales_account
 * @property string|null $bank_account
 * @property string|null $bank_account_name
 * @property array{standard: string, zero: string, exempt: string}|null $tax_codes
 * @property Carbon|null $invoices_pulled_at
 * @property Carbon|null $payments_pulled_at
 * @property Carbon|null $last_synced_at
 * @property string|null $last_error
 * @property string|null $connected_by
 */
final class SyncConnection extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'acc_sync_connections';

    protected $fillable = ['company_id', 'provider', 'tenant_id', 'tenant_name', 'refresh_token', 'status', 'start_on', 'send', 'bring', 'sales_account',
        'bank_account', 'bank_account_name', 'tax_codes', 'invoices_pulled_at', 'payments_pulled_at', 'last_synced_at', 'last_error', 'connected_by'];

    protected $hidden = ['refresh_token'];

    protected function casts(): array
    {
        return ['refresh_token' => TenantEncrypted::class, 'start_on' => 'date', 'tax_codes' => 'array', 'send' => 'boolean', 'bring' => 'boolean', 'invoices_pulled_at' => 'datetime',
            'payments_pulled_at' => 'datetime', 'last_synced_at' => 'datetime'];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }
}
