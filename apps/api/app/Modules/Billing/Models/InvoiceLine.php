<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A line on an invoice or credit note (Sprint 22C).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $invoice_id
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
 * @property string|null $deposit_invoice_id on a "Less deposit paid" line: the deposit invoice it takes off
 */
final class InvoiceLine extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public $timestamps = false;

    protected bool $companyScoped = true;

    protected $table = 'billing_invoice_lines';

    protected $fillable = ['company_id', 'invoice_id', 'position', 'kind', 'description', 'item_id', 'quantity_milli', 'unit', 'unit_price_minor',
        'discount_bp', 'vat_code', 'vat_rate_bp', 'net_minor', 'vat_minor', 'total_minor', 'deposit_invoice_id'];

    protected function casts(): array
    {
        return ['position' => 'integer', 'quantity_milli' => 'integer', 'unit_price_minor' => 'integer', 'discount_bp' => 'integer',
            'vat_rate_bp' => 'integer', 'net_minor' => 'integer', 'vat_minor' => 'integer', 'total_minor' => 'integer'];
    }
}
