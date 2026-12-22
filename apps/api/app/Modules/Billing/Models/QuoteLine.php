<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A line on a quote: an item, or a heading that groups the lines below it.
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $quote_id
 * @property int $position
 * @property string $kind item | heading
 * @property string $description
 * @property string|null $item_id
 * @property int $quantity_milli
 * @property string|null $unit
 * @property int $unit_price_minor
 * @property int $discount_bp
 * @property string $vat_code standard | zero | exempt | none
 * @property int $vat_rate_bp
 * @property int $net_minor
 * @property int $vat_minor
 * @property int $total_minor
 * @property bool $optional the client may leave it out
 * @property bool $selected counted in the total
 */
final class QuoteLine extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public $timestamps = false;

    protected bool $companyScoped = true;

    protected $table = 'billing_quote_lines';

    protected $fillable = ['company_id', 'quote_id', 'position', 'kind', 'description', 'item_id', 'quantity_milli', 'unit', 'unit_price_minor',
        'discount_bp', 'vat_code', 'vat_rate_bp', 'net_minor', 'vat_minor', 'total_minor', 'optional', 'selected'];

    protected function casts(): array
    {
        return ['position' => 'integer', 'quantity_milli' => 'integer', 'unit_price_minor' => 'integer', 'discount_bp' => 'integer',
            'vat_rate_bp' => 'integer', 'net_minor' => 'integer', 'vat_minor' => 'integer', 'total_minor' => 'integer', 'optional' => 'boolean', 'selected' => 'boolean'];
    }
}
