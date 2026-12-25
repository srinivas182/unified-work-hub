<?php

declare(strict_types=1);

namespace App\Modules\Buddy\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * What one person calls the assistant (Sprint 47B). Only they see it.
 *
 * @property string $user_id
 * @property string $nickname
 */
final class BuddyNickname extends Model
{
    use BelongsToTenant;

    public $incrementing = false;

    protected $table = 'buddy_nicknames';

    protected $primaryKey = 'user_id';

    protected $keyType = 'string';

    protected $fillable = ['user_id', 'nickname'];
}
