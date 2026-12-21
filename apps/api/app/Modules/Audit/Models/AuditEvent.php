<?php

declare(strict_types=1);

namespace App\Modules\Audit\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * One audit log entry. Append-only: the database refuses updates and deletes.
 *
 * @property string $id
 * @property string $group_id
 * @property string|null $company_id
 * @property string|null $actor_id
 * @property string|null $actor_name
 * @property string $actor_type
 * @property string $action
 * @property string|null $subject_type
 * @property string|null $subject_id
 * @property array<string, mixed> $changes
 * @property string|null $ip
 * @property string|null $device
 * @property Carbon $occurred_at
 */
final class AuditEvent extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public $timestamps = false;

    protected bool $companyScoped = true;

    protected bool $groupWideRows = true;

    protected $fillable = [
        'company_id', 'actor_id', 'actor_name', 'actor_type', 'action',
        'subject_type', 'subject_id', 'changes', 'ip', 'device', 'occurred_at',
    ];

    protected function casts(): array
    {
        return ['changes' => 'array', 'occurred_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        self::updating(static fn (): never => throw new LogicException('Audit events cannot be changed.'));
        self::deleting(static fn (): never => throw new LogicException('Audit events cannot be deleted.'));
    }
}
