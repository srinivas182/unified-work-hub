<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A person's request for a copy of their data, or for it to be deleted (Sprint 31D).
 *
 * @property string $id
 * @property string $group_id
 * @property string $user_id
 * @property string $kind export|delete
 * @property string $status preparing|ready|expired|waiting|done|declined
 * @property string|null $note
 * @property string|null $answer
 * @property list<string>|null $kept
 * @property string|null $decided_by
 * @property Carbon|null $decided_at
 * @property string|null $path
 * @property Carbon|null $expires_at
 * @property Carbon|null $due_on
 * @property Carbon $created_at
 */
final class PrivacyRequest extends Model
{
    public const EXPORT = 'export';

    public const DELETE = 'delete';

    public const PREPARING = 'preparing';

    public const READY = 'ready';

    public const EXPIRED = 'expired';

    public const WAITING = 'waiting';

    public const DONE = 'done';

    public const DECLINED = 'declined';

    use BelongsToTenant;
    use HasUuids;

    protected $table = 'privacy_requests';

    protected $fillable = ['user_id', 'kind', 'status', 'note', 'answer', 'kept', 'decided_by', 'decided_at', 'path', 'expires_at', 'due_on'];

    protected function casts(): array
    {
        return ['kept' => 'array', 'decided_at' => 'datetime', 'expires_at' => 'datetime', 'due_on' => 'date'];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }
}
