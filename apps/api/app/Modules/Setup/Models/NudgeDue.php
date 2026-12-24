<?php

declare(strict_types=1);

namespace App\Modules\Setup\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * When a workspace's next getting-started tip is due. No workspace context:
 * the daily command reads it to know which workspaces to visit.
 *
 * @property string $group_id
 * @property Carbon $remind_on
 */
final class NudgeDue extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $table = 'setup_nudge_due';

    protected $primaryKey = 'group_id';

    protected $keyType = 'string';

    protected $fillable = ['group_id', 'remind_on'];

    protected function casts(): array
    {
        return ['remind_on' => 'date'];
    }
}
