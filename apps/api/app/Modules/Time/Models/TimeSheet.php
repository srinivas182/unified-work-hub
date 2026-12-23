<?php

declare(strict_types=1);

namespace App\Modules\Time\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One person's week in one company: open, sent for approval, approved or sent back.
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $user_id
 * @property Carbon $week_start
 * @property string $status
 * @property string|null $approval_request_id
 * @property int $total_minutes
 * @property Carbon|null $submitted_at
 * @property Carbon|null $decided_at
 */
final class TimeSheet extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const OPEN = 'open';

    public const SUBMITTED = 'submitted';

    public const APPROVED = 'approved';

    public const RETURNED = 'returned';

    protected bool $companyScoped = true;

    protected $table = 'time_sheets';

    protected $fillable = ['company_id', 'user_id', 'week_start', 'status', 'approval_request_id', 'total_minutes', 'submitted_at', 'decided_at'];

    protected function casts(): array
    {
        return ['week_start' => 'date', 'total_minutes' => 'integer', 'submitted_at' => 'datetime', 'decided_at' => 'datetime'];
    }

    public function locked(): bool
    {
        return in_array($this->status, [self::SUBMITTED, self::APPROVED], true);
    }
}
