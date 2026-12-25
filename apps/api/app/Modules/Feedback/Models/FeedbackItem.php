<?php

declare(strict_types=1);

namespace App\Modules\Feedback\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $group_id
 * @property string $kind
 * @property string $title
 * @property string|null $details
 * @property string|null $page
 * @property string $created_by
 * @property string $status
 * @property string|null $credit_name
 * @property string|null $reply
 * @property int $votes
 * @property int|null $reward_minor what HQ gave the workspace for it (Sprint 30D)
 * @property Carbon|null $sent_to_hq_at
 * @property Carbon|null $created_at
 */
final class FeedbackItem extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const KINDS = ['idea', 'issue'];

    public const STATUSES = ['new', 'planned', 'working', 'done', 'declined'];

    protected $table = 'feedback_items';

    protected $attributes = ['status' => 'new', 'votes' => 0];

    protected $fillable = ['kind', 'title', 'details', 'page', 'created_by', 'status', 'reply', 'votes', 'sent_to_hq_at', 'reward_minor', 'credit_name'];

    protected function casts(): array
    {
        return ['votes' => 'integer', 'sent_to_hq_at' => 'datetime', 'reward_minor' => 'integer'];
    }
}
