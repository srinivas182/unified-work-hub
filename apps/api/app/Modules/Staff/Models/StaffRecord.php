<?php

declare(strict_types=1);

namespace App\Modules\Staff\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Someone who works for a company (Sprint 25D).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string|null $user_id
 * @property string|null $invitation_id
 * @property string $full_name
 * @property string $job_title
 * @property string|null $department
 * @property string|null $manager_id
 * @property string $employment_type
 * @property Carbon $start_date
 * @property Carbon|null $end_date
 * @property string|null $work_email
 * @property string|null $work_phone
 * @property string|null $first_day_note
 * @property string|null $onboarding_job_id
 * @property string|null $leaving_job_id
 * @property string|null $created_by
 * @property Carbon|null $left_at when the last day was over and Identity and Payroll were told
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class StaffRecord extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const TYPES = ['permanent', 'fixed_term', 'part_time', 'contractor'];

    protected bool $companyScoped = true;

    protected $table = 'staff_records';

    protected $fillable = ['company_id', 'user_id', 'invitation_id', 'full_name', 'job_title', 'department', 'manager_id', 'employment_type', 'start_date', 'end_date',
        'work_email', 'work_phone', 'first_day_note', 'onboarding_job_id', 'leaving_job_id', 'created_by'];

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date', 'left_at' => 'datetime'];
    }
}
