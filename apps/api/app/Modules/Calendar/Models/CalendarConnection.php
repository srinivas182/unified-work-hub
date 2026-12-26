<?php

declare(strict_types=1);

namespace App\Modules\Calendar\Models;

use App\Support\Security\TenantEncrypted;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A person's own Outlook or Google calendar, connected for two-way sync.
 * Only its owner can read it (row-level security); tokens are encrypted.
 *
 * @property string $id
 * @property string $group_id
 * @property string $user_id
 * @property string $provider
 * @property string $address
 * @property array<string, mixed>|null $credentials
 * @property string|null $sync_cursor
 * @property bool $sync_deadlines
 * @property string $status
 * @property string|null $last_error
 * @property Carbon|null $last_synced_at
 */
final class CalendarConnection extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'calendar_connections';

    protected $fillable = ['user_id', 'provider', 'address', 'credentials', 'sync_cursor', 'sync_deadlines', 'status', 'last_error', 'last_synced_at'];

    protected $hidden = ['credentials', 'sync_cursor'];

    protected function casts(): array
    {
        return ['credentials' => TenantEncrypted::class.':array', 'sync_cursor' => TenantEncrypted::class, 'sync_deadlines' => 'boolean', 'last_synced_at' => 'datetime'];
    }
}
