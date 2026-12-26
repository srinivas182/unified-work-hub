<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Models;

use App\Support\Security\TenantEncrypted;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A mailbox feeding a shared inbox: a connected Microsoft 365 or Google
 * mailbox, or a forwarding address. company_id null = the group's inbox.
 * Provider tokens are encrypted at rest and never leave the API.
 *
 * @property string $id
 * @property string $group_id
 * @property string|null $company_id
 * @property string $name
 * @property string $kind
 * @property string $address
 * @property string|null $public_address
 * @property string $status
 * @property array<string, mixed>|null $credentials
 * @property string|null $sync_cursor
 * @property Carbon|null $last_synced_at
 * @property string|null $last_error
 * @property string|null $created_by
 * @property string|null $external_id
 * @property string|null $account_id
 * @property array<string, mixed> $settings
 * @property Carbon|null $created_at
 */
final class Mailbox extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const KIND_FORWARDING = 'forwarding';

    public const KIND_MICROSOFT = 'microsoft';

    public const KIND_GOOGLE = 'google';

    public const KIND_WHATSAPP = 'whatsapp';

    /** Any email account with IMAP and SMTP (Sprint 21A). */
    public const KIND_IMAP = 'imap';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_NEEDS_RECONNECT = 'needs_reconnect';

    public const STATUS_PAUSED = 'paused';

    /** Access removed by the company; the history stays. */
    public const STATUS_DISCONNECTED = 'disconnected';

    protected bool $companyScoped = true;

    protected bool $groupWideRows = true;

    protected $table = 'inbox_mailboxes';

    protected $fillable = ['company_id', 'name', 'kind', 'address', 'public_address', 'status', 'credentials', 'sync_cursor', 'last_synced_at', 'last_error', 'created_by', 'external_id', 'account_id', 'settings'];

    protected $hidden = ['credentials', 'sync_cursor'];

    protected function casts(): array
    {
        return ['credentials' => TenantEncrypted::class.':array', 'sync_cursor' => TenantEncrypted::class, 'last_synced_at' => 'datetime', 'settings' => 'array'];
    }

    /** A connected email mailbox (Microsoft 365, Google or IMAP): synced and sends as itself. */
    public function isConnected(): bool
    {
        return in_array($this->kind, [self::KIND_MICROSOFT, self::KIND_GOOGLE, self::KIND_IMAP], true);
    }

    public function isWhatsApp(): bool
    {
        return $this->kind === self::KIND_WHATSAPP;
    }
}
