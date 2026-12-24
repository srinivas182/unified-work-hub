<?php

declare(strict_types=1);

namespace App\Modules\Payroll\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A pay run (Sprint 37C).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $frequency
 * @property Carbon $period_start
 * @property Carbon $period_end
 * @property Carbon $pay_date
 * @property string $label
 * @property string $status draft|finalised
 * @property int|null $number
 * @property int $gross_minor
 * @property int $paye_minor
 * @property int $uif_minor
 * @property int $sdl_minor
 * @property int $deductions_minor
 * @property int $employer_minor
 * @property int $net_minor
 * @property string|null $created_by
 * @property string|null $finalised_by
 * @property Carbon|null $finalised_at
 * @property int|null $lines_count
 * @property string|null $approval_request_id
 * @property string|null $approval_status
 * @property Carbon|null $approval_decided_at
 */
final class PayRun extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'pay_runs';

    protected $fillable = ['company_id', 'frequency', 'period_start', 'period_end', 'pay_date', 'label', 'status', 'number', 'gross_minor', 'paye_minor', 'uif_minor', 'sdl_minor',
        'deductions_minor', 'employer_minor', 'net_minor', 'created_by', 'finalised_by', 'finalised_at', 'approval_request_id', 'approval_status', 'approval_decided_at'];

    protected function casts(): array
    {
        return ['period_start' => 'date', 'period_end' => 'date', 'pay_date' => 'date', 'number' => 'integer', 'gross_minor' => 'integer', 'paye_minor' => 'integer',
            'uif_minor' => 'integer', 'sdl_minor' => 'integer', 'deductions_minor' => 'integer', 'employer_minor' => 'integer', 'net_minor' => 'integer', 'finalised_at' => 'datetime', 'approval_decided_at' => 'datetime'];
    }

    /** @return HasMany<PayRunLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(PayRunLine::class, 'run_id');
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }
}
