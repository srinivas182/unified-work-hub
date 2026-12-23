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
 * @property list<int> $work_days
 * @property int|null $max_away
 */
final class LeaveSetting extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected $table = 'leave_settings';

    protected $fillable = ['company_id', 'work_days', 'max_away'];

    protected function casts(): array
    {
        return ['work_days' => 'array', 'max_away' => 'integer'];
    }
}
