<?php

declare(strict_types=1);

namespace App\Modules\Targets\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The time target clock of one job: "respond" (pick it up) or "resolve" (finish it).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $job_id
 * @property string|null $rule_id
 * @property string $kind
 * @property int $target_minutes
 * @property int $used_minutes
 * @property Carbon|null $running_since
 * @property Carbon|null $due_at
 * @property Carbon|null $reminded_at
 * @property Carbon|null $warned_at
 * @property Carbon|null $missed_at
 * @property int $escalation_level
 * @property Carbon|null $stopped_at
 * @property string|null $outcome
 * @property list<array{after_minutes: int, to: list<array<string, string>>}> $escalation
 * @property int $remind_at
 * @property int $warn_at
 */
final class Clock extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected $table = 'target_clocks';

    protected $fillable = ['company_id', 'job_id', 'rule_id', 'kind', 'target_minutes', 'used_minutes', 'running_since', 'due_at', 'reminded_at', 'warned_at', 'missed_at', 'escalation_level', 'stopped_at', 'outcome', 'escalation', 'remind_at', 'warn_at'];

    protected function casts(): array
    {
        return [
            'running_since' => 'datetime', 'due_at' => 'datetime', 'reminded_at' => 'datetime', 'warned_at' => 'datetime', 'missed_at' => 'datetime',
            'stopped_at' => 'datetime', 'escalation' => 'array', 'target_minutes' => 'integer', 'used_minutes' => 'integer', 'escalation_level' => 'integer',
            'remind_at' => 'integer', 'warn_at' => 'integer',
        ];
    }
}
