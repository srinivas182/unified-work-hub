<?php

declare(strict_types=1);

namespace App\Modules\Delivery\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A driver's licence and PrDP dates in one company (Sprint 28B-2).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $user_id
 * @property Carbon|null $licence_expires_on
 * @property string|null $licence_code
 * @property Carbon|null $prdp_expires_on
 * @property list<string> $reminded
 */
final class DriverPapers extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected $table = 'delivery_driver_papers';

    protected $fillable = ['company_id', 'user_id', 'licence_expires_on', 'licence_code', 'prdp_expires_on', 'reminded'];

    protected function casts(): array
    {
        return ['licence_expires_on' => 'date', 'prdp_expires_on' => 'date', 'reminded' => 'array'];
    }
}
