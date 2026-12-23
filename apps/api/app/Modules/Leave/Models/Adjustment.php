<?php

declare(strict_types=1);

namespace App\Modules\Leave\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Sprint 26A (ADR-0063).
 *
 * @property string $id
 * @property string $company_id
 * @property string $staff_record_id
 * @property string $leave_type_id
 * @property float $days
 * @property Carbon $effective_on
 * @property string $reason
 * @property string|null $created_by
 * @property Carbon $created_at
 */
final class Adjustment extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected $table = 'leave_adjustments';

    protected $fillable = ['company_id', 'staff_record_id', 'leave_type_id', 'days', 'effective_on', 'reason', 'created_by'];

    protected function casts(): array
    {
        return ['days' => 'float', 'effective_on' => 'date'];
    }
}
