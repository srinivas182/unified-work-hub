<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * How much of one order line arrived, and anything wrong with it.
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $receipt_id
 * @property string $order_line_id
 * @property int $quantity_milli
 * @property string|null $problem
 */
final class ReceiptLine extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public $timestamps = false;

    protected bool $companyScoped = true;

    protected $table = 'purchasing_receipt_lines';

    protected $fillable = ['company_id', 'receipt_id', 'order_line_id', 'quantity_milli', 'problem'];

    protected function casts(): array
    {
        return ['quantity_milli' => 'integer'];
    }
}
