<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A line on a purchase request.
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property int $position
 * @property string $description
 * @property int $quantity_milli
 * @property string|null $unit
 * @property int $unit_price_minor
 * @property string $vat_code
 * @property int $vat_rate_bp
 * @property int $net_minor
 * @property int $vat_minor
 * @property int $total_minor
 * @property string|null $stock_item_id
 * @property string $request_id
 */
final class PurchaseRequestLine extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public $timestamps = false;

    protected bool $companyScoped = true;

    protected $table = 'purchasing_request_lines';

    protected $fillable = ['company_id', 'position', 'description', 'quantity_milli', 'unit', 'unit_price_minor', 'vat_code', 'vat_rate_bp', 'net_minor', 'vat_minor', 'total_minor', 'request_id', 'stock_item_id'];

    protected function casts(): array
    {
        return ['position' => 'integer', 'quantity_milli' => 'integer', 'unit_price_minor' => 'integer', 'vat_rate_bp' => 'integer', 'net_minor' => 'integer', 'vat_minor' => 'integer', 'total_minor' => 'integer'];
    }
}
