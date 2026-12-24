<?php

declare(strict_types=1);

namespace App\Modules\Payroll\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * A regular earning or deduction for one employee (Sprint 37A): a fixed amount each period, or a percentage of basic.
 *
 * @property string $id
 * @property string $company_id
 * @property string $employee_id
 * @property string $item_id
 * @property int|null $amount_minor
 * @property int|null $percent_bp
 */
final class EmployeeItem extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'pay_employee_items';

    protected $fillable = ['company_id', 'employee_id', 'item_id', 'amount_minor', 'percent_bp'];

    protected function casts(): array
    {
        return ['amount_minor' => 'integer', 'percent_bp' => 'integer'];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }
}
