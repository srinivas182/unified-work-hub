<?php

declare(strict_types=1);

namespace App\Modules\Buddy\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A person's conversation with the assistant (Sprint 47B). Only they see it.
 *
 * @property string $id
 * @property string|null $company_id
 * @property string $user_id
 * @property string $channel
 * @property string|null $title
 * @property Carbon $updated_at
 */
final class BuddyConversation extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'buddy_conversations';

    protected $fillable = ['company_id', 'user_id', 'channel', 'title'];

    /** @return HasMany<BuddyMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(BuddyMessage::class, 'conversation_id');
    }
}
