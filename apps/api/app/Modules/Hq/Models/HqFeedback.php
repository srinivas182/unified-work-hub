<?php

declare(strict_types=1);

namespace App\Modules\Hq\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An idea or issue from a workspace, copied for HQ triage.
 *
 * @property string $id
 * @property string $group_id
 * @property string $cell
 * @property string $kind
 * @property string $title
 * @property string|null $details
 * @property string|null $page
 * @property int $votes
 * @property string|null $credit
 * @property string $status
 * @property string|null $reply
 * @property string|null $merged_into the item this one is the same as (Sprint 30C)
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class HqFeedback extends Model
{
    public $incrementing = false;

    protected $table = 'hq_feedback';

    protected $keyType = 'string';

    protected $fillable = ['id', 'group_id', 'cell', 'kind', 'title', 'details', 'page', 'votes', 'status', 'reply', 'merged_into', 'credit'];

    protected function casts(): array
    {
        return ['votes' => 'integer'];
    }
}
