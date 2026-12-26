<?php

declare(strict_types=1);

namespace App\Modules\Hq\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A module or industry pack's place in the public launch (Sprint 50, ADR-0143).
 *
 * @property string $key
 * @property string|null $decision
 * @property string|null $note
 * @property string|null $decided_by
 * @property string|null $fit_confirmed_by
 * @property Carbon|null $fit_confirmed_on
 * @property string|null $fit_note
 * @property Carbon|null $updated_at
 */
final class LaunchScopeItem extends Model
{
    public const DECISIONS = ['in', 'later', 'out'];

    public $incrementing = false;

    protected $table = 'hq_launch_scope';

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    protected $fillable = ['key', 'decision', 'note', 'decided_by', 'fit_confirmed_by', 'fit_confirmed_on', 'fit_note'];

    protected function casts(): array
    {
        return ['fit_confirmed_on' => 'date'];
    }
}
