<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A saved product or service with its price, per company (Sprint 22A).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $name
 * @property string|null $unit
 * @property int $unit_price_minor
 * @property string $vat_code standard | zero | exempt
 * @property bool $archived
 * @property int $used_count
 * @property Carbon|null $last_used_at
 * @property string|null $created_by
 */
final class Item extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected $table = 'billing_items';

    protected $fillable = ['company_id', 'name', 'unit', 'unit_price_minor', 'vat_code', 'archived', 'used_count', 'last_used_at', 'created_by'];

    protected function casts(): array
    {
        return ['unit_price_minor' => 'integer', 'archived' => 'boolean', 'used_count' => 'integer', 'last_used_at' => 'datetime'];
    }
}
