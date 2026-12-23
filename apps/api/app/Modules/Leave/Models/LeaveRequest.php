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
 * @property string|null $user_id
 * @property string $leave_type_id
 * @property Carbon $starts_on
 * @property Carbon $ends_on
 * @property bool $start_half
 * @property bool $end_half
 * @property float $days
 * @property string $status
 * @property string|null $reason
 * @property string|null $created_by
 * @property string|null $decided_by
 * @property Carbon|null $decided_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class LeaveRequest extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const DECLINED = 'declined';

    public const CANCELLED = 'cancelled';

    protected bool $companyScoped = true;

    protected $table = 'leave_requests';

    protected $fillable = ['company_id', 'staff_record_id', 'user_id', 'leave_type_id', 'starts_on', 'ends_on', 'start_half', 'end_half', 'days', 'status', 'reason', 'created_by', 'decided_by', 'decided_at'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'start_half' => 'boolean', 'end_half' => 'boolean', 'days' => 'float', 'decided_at' => 'datetime'];
    }
}
