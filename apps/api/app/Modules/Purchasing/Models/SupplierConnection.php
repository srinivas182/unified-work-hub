<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A supplier's system connected to one company: their API key and our signed updates to them.
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $supplier_id
 * @property string $status
 * @property string|null $webhook_url
 * @property string|null $contact_email
 * @property string $requested_via
 * @property string|null $requested_by
 * @property string|null $key_prefix
 * @property string|null $key_hash
 * @property string|null $reveal_enc
 * @property string|null $secret_enc
 * @property string|null $old_secret_enc
 * @property Carbon|null $old_secret_until
 * @property string|null $decided_by
 * @property Carbon|null $decided_at
 * @property Carbon|null $last_used_at
 * @property int $failures
 * @property string|null $paused_reason
 * @property Carbon $created_at
 */
final class SupplierConnection extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const REQUESTED = 'requested';

    public const ACTIVE = 'active';

    public const PAUSED = 'paused';

    public const REVOKED = 'revoked';

    protected bool $companyScoped = true;

    protected $table = 'purchasing_supplier_connections';

    protected $fillable = ['company_id', 'supplier_id', 'status', 'webhook_url', 'contact_email', 'requested_via', 'requested_by', 'key_prefix', 'key_hash',
        'reveal_enc', 'secret_enc', 'old_secret_enc', 'old_secret_until', 'decided_by', 'decided_at', 'last_used_at', 'failures', 'paused_reason'];

    protected $hidden = ['key_hash', 'reveal_enc', 'secret_enc', 'old_secret_enc'];

    protected function casts(): array
    {
        return ['old_secret_until' => 'datetime', 'decided_at' => 'datetime', 'last_used_at' => 'datetime', 'failures' => 'integer'];
    }
}
