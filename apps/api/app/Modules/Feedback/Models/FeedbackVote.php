<?php

declare(strict_types=1);

namespace App\Modules\Feedback\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $group_id
 * @property string $item_id
 * @property string $user_id
 */
final class FeedbackVote extends Model
{
    use BelongsToTenant;

    public $incrementing = false;

    public const UPDATED_AT = null;

    protected $table = 'feedback_votes';

    protected $primaryKey = 'item_id';

    protected $keyType = 'string';

    protected $fillable = ['item_id', 'user_id'];
}
