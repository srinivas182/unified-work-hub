<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Money paid to a supplier against one invoice (Sprint R3): marked by hand,
 * from a bank batch marked paid, or from a bank statement line matched in
 * Accounting. Undoing keeps the row, with when and who.
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $invoice_id
 * @property string|null $supplier_id
 * @property string|null $batch_id
 * @property int $amount_minor
 * @property string $currency
 * @property Carbon $paid_on
 * @property string|null $reference
 * @property string $source
 * @property string|null $bank_line_id
 * @property string|null $recorded_by
 * @property Carbon|null $removed_at
 * @property string|null $removed_by
 * @property Carbon $created_at
 */
final class SupplierPayment extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const HAND = 'hand';

    public const BATCH = 'batch';

    public const BANK = 'bank';

    public $timestamps = false;

    protected bool $companyScoped = true;

    protected $table = 'purchasing_supplier_payments';

    protected $fillable = ['company_id', 'invoice_id', 'supplier_id', 'batch_id', 'amount_minor', 'currency', 'paid_on', 'reference', 'source', 'bank_line_id', 'recorded_by', 'removed_at', 'removed_by', 'created_at'];

    protected function casts(): array
    {
        return ['amount_minor' => 'integer', 'paid_on' => 'date', 'removed_at' => 'datetime', 'created_at' => 'datetime'];
    }
}
