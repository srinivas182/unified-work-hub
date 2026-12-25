<?php

declare(strict_types=1);

namespace App\Modules\ControlPlane\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A workspace moving from one cell to another (Sprint 47A-2, ADR-0134).
 *
 * @property string $id
 * @property string $group_id
 * @property string $from_cell_id
 * @property string $to_cell_id
 * @property string $status
 * @property list<array{step: string, status: string, at: string}> $steps
 * @property array<string, int> $tables
 * @property int|null $bytes
 * @property string|null $error
 * @property string|null $requested_by
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 * @property Carbon $created_at
 */
final class CellMove extends Model
{
    use HasUuids;

    /** In order: freeze and export on the old cell, carry the archive, import and check on the new one, switch the address, clear the old cell. */
    public const STEPS = ['export', 'carry', 'import', 'switch', 'clear'];

    public const OPEN = ['waiting', 'copying', 'switching'];

    protected $table = 'cp_group_moves';

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'waiting', 'steps' => '[]', 'tables' => '{}'];

    protected $fillable = ['group_id', 'from_cell_id', 'to_cell_id', 'status', 'steps', 'tables', 'bytes', 'error', 'requested_by', 'started_at', 'finished_at'];

    protected function casts(): array
    {
        return ['steps' => 'array', 'tables' => 'array', 'bytes' => 'integer', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }
}
