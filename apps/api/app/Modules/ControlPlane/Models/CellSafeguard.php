<?php

declare(strict_types=1);

namespace App\Modules\ControlPlane\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A hosting safeguard HQ confirmed for a cell (Sprint 48A, ADR-0139).
 *
 * @property string $id
 * @property string $cell_id
 * @property string $key
 * @property string $note
 * @property string $confirmed_by
 * @property Carbon $confirmed_at
 */
final class CellSafeguard extends Model
{
    use HasUuids;

    protected $table = 'cp_cell_safeguards';

    protected $fillable = ['cell_id', 'key', 'note', 'confirmed_by', 'confirmed_at'];

    protected function casts(): array
    {
        return ['confirmed_at' => 'datetime'];
    }
}
