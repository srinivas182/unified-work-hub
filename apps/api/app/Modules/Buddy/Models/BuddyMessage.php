<?php

declare(strict_types=1);

namespace App\Modules\Buddy\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $conversation_id
 * @property string $user_id
 * @property string $role
 * @property string $text
 * @property string|null $plan_id
 * @property list<string> $looked_at
 * @property Carbon $created_at
 */
final class BuddyMessage extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'buddy_messages';

    /** @var array<string, mixed> */
    protected $attributes = ['looked_at' => '[]'];

    protected $fillable = ['conversation_id', 'user_id', 'role', 'text', 'plan_id', 'looked_at'];

    protected function casts(): array
    {
        return ['looked_at' => 'array'];
    }
}
