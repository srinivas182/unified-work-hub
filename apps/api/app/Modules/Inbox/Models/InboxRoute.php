<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Finds the workspace for a call that arrives without one: email sent to a
 * forwarding address, or a Microsoft/Google change notification. Holds no
 * personal data: a key, where it goes, and a hash of the shared secret.
 * Deliberately outside row-level security, because it is read before the
 * workspace is known; only the Inbox module reads it.
 *
 * @property string $key
 * @property string $group_id
 * @property string|null $company_id
 * @property string $mailbox_id
 * @property string|null $secret_hash
 * @property Carbon|null $expires_at
 */
final class InboxRoute extends Model
{
    public $incrementing = false;

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    protected $table = 'inbox_routes';

    protected $fillable = ['key', 'group_id', 'company_id', 'mailbox_id', 'secret_hash', 'expires_at'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }
}
