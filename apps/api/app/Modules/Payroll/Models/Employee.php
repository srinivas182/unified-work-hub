<?php

declare(strict_types=1);

namespace App\Modules\Payroll\Models;

use App\Support\Security\TenantEncrypted;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Someone on the payroll (Sprint 37A). Tax number, ID number and bank account are encrypted at rest and never sent back whole.
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $staff_record_id
 * @property string $employee_number
 * @property string $basis salary|hourly
 * @property string $frequency monthly|fortnightly|weekly
 * @property int|null $salary_minor
 * @property int|null $hourly_rate_minor
 * @property int $hours_per_week
 * @property string|null $tax_number
 * @property string|null $id_number
 * @property string|null $id_last4
 * @property Carbon|null $date_of_birth
 * @property int $medical_members
 * @property string|null $bank
 * @property string|null $bank_account
 * @property string|null $bank_last4
 * @property string|null $bank_branch
 * @property string|null $bank_account_type
 * @property string $status active|left
 * @property Carbon|null $last_day their last day, from Staff
 * @property string|null $home_street
 * @property string|null $home_suburb
 * @property string|null $home_city
 * @property string|null $home_postal_code
 * @property array{bank?: string|null, bank_account?: string, bank_last4?: string, bank_branch?: string|null, bank_account_type?: string|null}|null $pending_bank
 * @property string|null $pending_bank_by
 * @property Carbon|null $pending_bank_at
 * @property Carbon $created_at
 */
final class Employee extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'pay_employees';

    protected $fillable = ['company_id', 'staff_record_id', 'employee_number', 'basis', 'frequency', 'salary_minor', 'hourly_rate_minor', 'hours_per_week', 'tax_number',
        'id_number', 'id_last4', 'date_of_birth', 'medical_members', 'bank', 'bank_account', 'bank_last4', 'bank_branch', 'bank_account_type', 'status',
        'home_street', 'home_suburb', 'home_city', 'home_postal_code'];

    protected $hidden = ['tax_number', 'id_number', 'bank_account', 'home_street', 'pending_bank'];

    protected function casts(): array
    {
        return ['salary_minor' => 'integer', 'hourly_rate_minor' => 'integer', 'hours_per_week' => 'integer', 'tax_number' => TenantEncrypted::class, 'id_number' => TenantEncrypted::class,
            'date_of_birth' => 'date', 'medical_members' => 'integer', 'bank_account' => TenantEncrypted::class, 'home_street' => TenantEncrypted::class,
            'pending_bank' => TenantEncrypted::class.':array', 'pending_bank_at' => 'datetime', 'last_day' => 'date'];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }
}
