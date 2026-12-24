<?php

declare(strict_types=1);

namespace App\Modules\Payroll\Models;

use App\Modules\Payroll\Services\Tax\PayCalculator;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * One person's payslip in a pay run (Sprint 37C).
 *
 * @phpstan-import-type Payslip from PayCalculator
 *
 * @property string $id
 * @property string $company_id
 * @property string $run_id
 * @property string $employee_id
 * @property string $employee_number
 * @property string $name
 * @property array{hours?: int|null, overtime_hours?: float, double_hours?: float, extras?: list<array{item_id: string, amount_minor: int}>} $inputs
 * @property Payslip $payslip
 * @property int $gross_minor
 * @property int $net_minor
 */
final class PayRunLine extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'pay_run_lines';

    protected $fillable = ['company_id', 'run_id', 'employee_id', 'employee_number', 'name', 'inputs', 'payslip', 'gross_minor', 'net_minor'];

    protected function casts(): array
    {
        return ['inputs' => 'array', 'payslip' => 'array', 'gross_minor' => 'integer', 'net_minor' => 'integer'];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }
}
