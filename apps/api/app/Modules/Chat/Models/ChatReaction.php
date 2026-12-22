<?php

declare(strict_types=1);

namespace App\Modules\Chat\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * An emoji someone put on a message.
 *
 * @property string $message_id
 * @property string $user_id
 * @property string $emoji
 */
final class ChatReaction extends Model
{
    use BelongsToTenant;

    public const EMOJI = ['👍', '❤️', '😂', '🎉', '🙏', '✅'];

    public $incrementing = false;

    public $timestamps = false;

    protected $table = 'chat_reactions';

    protected $primaryKey = 'message_id';

    protected $fillable = ['message_id', 'user_id', 'emoji'];
}
