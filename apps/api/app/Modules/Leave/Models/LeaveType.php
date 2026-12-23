<?php

declare(strict_types=1);

namespace App\Modules\Leave\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Sprint 26A (ADR-0063).
 *
 * @property string $id
 * @property string $company_id
 * @property string $kind
 * @property string $name
 * @property string $color
 * @property bool $paid
 * @property float|null $weeks_per_cycle
 * @property float|null $days_per_cycle
 * @property int $cycle_months
 * @property string $accrual
 * @property bool $carry_over
 * @property float|null $carry_max
 * @property int $carry_months
 * @property int|null $note_after_days
 * @property int|null $min_service_months
 * @property string $counts
 * @property bool $active
 * @property int $position
 */
final class LeaveType extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected $table = 'leave_types';

    protected $fillable = ['company_id', 'kind', 'name', 'color', 'paid', 'weeks_per_cycle', 'days_per_cycle', 'cycle_months', 'accrual', 'carry_over', 'carry_max', 'carry_months', 'note_after_days', 'min_service_months', 'counts', 'active', 'position'];

    protected function casts(): array
    {
        return ['paid' => 'boolean', 'carry_over' => 'boolean', 'active' => 'boolean', 'weeks_per_cycle' => 'float', 'days_per_cycle' => 'float', 'carry_max' => 'float', 'cycle_months' => 'integer', 'carry_months' => 'integer', 'note_after_days' => 'integer', 'min_service_months' => 'integer', 'position' => 'integer'];
    }
}
