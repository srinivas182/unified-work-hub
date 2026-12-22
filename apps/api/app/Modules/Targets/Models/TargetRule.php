<?php

declare(strict_types=1);

namespace App\Modules\Targets\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $group_id
 * @property string|null $company_id
 * @property string $name
 * @property string|null $job_type
 * @property string|null $priority
 * @property int|null $respond_minutes
 * @property int $resolve_minutes
 * @property list<string> $pause_statuses
 * @property int $remind_at
 * @property int $warn_at
 * @property list<array{after_minutes: int, to: list<array<string, string>>}> $escalation
 * @property bool $active
 */
final class TargetRule extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected bool $groupWideRows = true;

    protected $table = 'target_rules';

    protected $fillable = ['company_id', 'name', 'job_type', 'priority', 'respond_minutes', 'resolve_minutes', 'pause_statuses', 'remind_at', 'warn_at', 'escalation', 'active'];

    /**
     * Supervisor when it's late, then the company owner after 2 working hours, then the group owner after a working day.
     *
     * @return list<array{after_minutes: int, to: list<array<string, string>>}>
     */
    public static function defaultEscalation(): array
    {
        return [
            ['after_minutes' => 0, 'to' => [['kind' => 'owner'], ['kind' => 'role', 'role' => 'supervisor']]],
            ['after_minutes' => 120, 'to' => [['kind' => 'role', 'role' => 'company_owner']]],
            ['after_minutes' => 540, 'to' => [['kind' => 'role', 'role' => 'group_owner']]],
        ];
    }

    protected function casts(): array
    {
        return ['pause_statuses' => 'array', 'escalation' => 'array', 'active' => 'boolean', 'respond_minutes' => 'integer', 'resolve_minutes' => 'integer', 'remind_at' => 'integer', 'warn_at' => 'integer'];
    }
}
