<?php

declare(strict_types=1);

namespace App\Modules\Hq\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A security alert from a cell or the control plane (Sprint 54D). Platform data, no tenant.
 *
 * @property string $id
 * @property string $cell
 * @property string|null $group_id
 * @property string $kind
 * @property string $severity
 * @property string $summary
 * @property array<string, scalar|null> $context
 * @property string|null $acknowledged_by
 * @property Carbon|null $acknowledged_at
 * @property Carbon $created_at
 */
final class HqSecurityAlert extends Model
{
    public $incrementing = false;

    public const UPDATED_AT = null;

    protected $table = 'hq_security_alerts';

    protected $keyType = 'string';

    protected $fillable = ['id', 'cell', 'group_id', 'kind', 'severity', 'summary', 'context', 'acknowledged_by', 'acknowledged_at'];

    protected function casts(): array
    {
        return ['context' => 'array', 'acknowledged_at' => 'datetime'];
    }
}
