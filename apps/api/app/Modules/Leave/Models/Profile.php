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
 * @property string $staff_record_id
 * @property list<int> $work_days
 */
final class Profile extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected $table = 'leave_profiles';

    protected $fillable = ['company_id', 'staff_record_id', 'work_days'];

    protected function casts(): array
    {
        return ['work_days' => 'array'];
    }
}
