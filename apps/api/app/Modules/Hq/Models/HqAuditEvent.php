<?php

declare(strict_types=1);

namespace App\Modules\Hq\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * What HQ staff did. Append-only (database trigger).
 *
 * @property string $id
 * @property string|null $staff_id
 * @property string|null $staff_name
 * @property string $action
 * @property string|null $subject_type
 * @property string|null $subject_id
 * @property array<string, mixed> $changes
 * @property string|null $ip
 * @property string|null $device
 * @property Carbon $occurred_at
 */
final class HqAuditEvent extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'hq_audit_events';

    protected $fillable = ['staff_id', 'staff_name', 'action', 'subject_type', 'subject_id', 'changes', 'ip', 'device', 'occurred_at'];

    protected function casts(): array
    {
        return ['changes' => 'array', 'occurred_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        self::updating(static fn (): never => throw new LogicException('HQ audit events cannot be changed.'));
        self::deleting(static fn (): never => throw new LogicException('HQ audit events cannot be deleted.'));
    }
}
