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
 * @property string $group_id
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
 * @property string|null $approval_request_id
 * @property string|null $cover_user_id
 * @property bool $hand_over
 * @property string|null $calendar_event_id
 * @property string|null $note_path
 * @property string|null $note_name
 * @property string|null $decision_comment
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

    protected $fillable = ['company_id', 'staff_record_id', 'user_id', 'leave_type_id', 'starts_on', 'ends_on', 'start_half', 'end_half', 'days', 'status', 'reason', 'created_by', 'decided_by', 'decided_at', 'approval_request_id', 'cover_user_id', 'hand_over', 'calendar_event_id', 'note_path', 'note_name', 'decision_comment'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'start_half' => 'boolean', 'end_half' => 'boolean', 'days' => 'float', 'decided_at' => 'datetime', 'hand_over' => 'boolean'];
    }
}
