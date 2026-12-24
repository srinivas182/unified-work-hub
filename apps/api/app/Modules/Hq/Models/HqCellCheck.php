<?php

declare(strict_types=1);

namespace App\Modules\Hq\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The last health check of a cell, from HQ every minute (Sprint 31B).
 *
 * @property string $cell
 * @property bool $ok
 * @property int $failures failed checks in a row
 * @property int|null $response_ms
 * @property Carbon $checked_at
 * @property Carbon|null $down_since
 */
final class HqCellCheck extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $primaryKey = 'cell';

    protected $keyType = 'string';

    protected $table = 'hq_cell_checks';

    protected $fillable = ['cell', 'ok', 'failures', 'response_ms', 'checked_at', 'down_since'];

    protected function casts(): array
    {
        return ['ok' => 'boolean', 'failures' => 'integer', 'response_ms' => 'integer', 'checked_at' => 'datetime', 'down_since' => 'datetime'];
    }
}
