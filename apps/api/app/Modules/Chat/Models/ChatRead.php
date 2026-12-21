<?php

declare(strict_types=1);

namespace App\Modules\Chat\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Where one person has read up to in a chat (only their own row is visible).
 *
 * @property string $room_id
 * @property string $user_id
 * @property Carbon|null $last_read_at
 */
final class ChatRead extends Model
{
    use BelongsToTenant;

    public $incrementing = false;

    public $timestamps = false;

    protected $primaryKey = 'room_id';

    protected $table = 'chat_reads';

    protected $fillable = ['room_id', 'user_id', 'last_read_at'];

    protected function casts(): array
    {
        return ['last_read_at' => 'datetime'];
    }
}
