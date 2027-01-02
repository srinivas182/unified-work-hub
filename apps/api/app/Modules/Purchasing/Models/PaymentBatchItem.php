<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One supplier invoice in a bank batch (Sprint R3). `holds` stays true while
 * the batch holds the invoice; a unique index on (invoice_id) where holds
 * keeps an invoice in one batch at a time.
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $batch_id
 * @property string $invoice_id
 * @property string $supplier_id
 * @property string $bank_account_id
 * @property int $amount_minor
 * @property bool $holds
 * @property string|null $outcome
 * @property Carbon $created_at
 */
final class PaymentBatchItem extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public $timestamps = false;

    protected bool $companyScoped = true;

    protected $table = 'purchasing_payment_batch_items';

    protected $fillable = ['company_id', 'batch_id', 'invoice_id', 'supplier_id', 'bank_account_id', 'amount_minor', 'holds', 'outcome', 'created_at'];

    protected function casts(): array
    {
        return ['amount_minor' => 'integer', 'holds' => 'boolean', 'created_at' => 'datetime'];
    }
}
