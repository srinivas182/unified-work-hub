<?php

declare(strict_types=1);

namespace App\Modules\Time\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Hourly rates for a person in a company (or the company's default when user_id is null).
 *
 * @property string $id
 * @property string $company_id
 * @property string|null $user_id
 * @property int|null $cost_rate_minor
 * @property int|null $bill_rate_minor
 * @property string $updated_by
 */
final class Rate extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected $table = 'time_rates';

    protected $fillable = ['company_id', 'user_id', 'cost_rate_minor', 'bill_rate_minor', 'updated_by'];

    protected function casts(): array
    {
        return ['cost_rate_minor' => 'integer', 'bill_rate_minor' => 'integer'];
    }
}
