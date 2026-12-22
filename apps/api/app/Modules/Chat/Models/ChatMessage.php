<?php

declare(strict_types=1);

namespace App\Modules\Chat\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $room_id
 * @property string $author_id
 * @property string $body
 * @property string|null $reply_to_id
 * @property Carbon|null $edited_at
 * @property Carbon|null $deleted_at
 * @property Carbon|null $created_at
 */
final class ChatMessage extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'chat_messages';

    protected $fillable = ['room_id', 'author_id', 'body', 'reply_to_id', 'edited_at', 'deleted_at'];

    protected function casts(): array
    {
        return ['edited_at' => 'datetime', 'deleted_at' => 'datetime'];
    }
}
