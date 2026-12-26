<?php

declare(strict_types=1);

namespace App\Modules\Hq\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A weekly pilot check-in with a customer (Sprint 49B, ADR-0142).
 *
 * @property string $id
 * @property string $group_id
 * @property Carbon $held_on
 * @property string $health
 * @property string|null $notes
 * @property list<array{text: string, who: string|null, due: string|null, done: bool}> $actions
 * @property string $recorded_by
 * @property Carbon $created_at
 */
final class HqCheckin extends Model
{
    use HasUuids;

    public const HEALTH = ['green', 'amber', 'red'];

    protected $table = 'hq_checkins';

    protected $fillable = ['group_id', 'held_on', 'health', 'notes', 'actions', 'recorded_by'];

    protected function casts(): array
    {
        return ['held_on' => 'date', 'actions' => 'array'];
    }
}
