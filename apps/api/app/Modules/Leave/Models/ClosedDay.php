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
 * @property Carbon $date
 * @property string $name
 */
final class ClosedDay extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected $table = 'leave_closed_days';

    protected $fillable = ['company_id', 'date', 'name'];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }
}
