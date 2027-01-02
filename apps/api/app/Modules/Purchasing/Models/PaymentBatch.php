<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A bank batch (Sprint R3, ADR-0169): supplier invoices ready to pay, put
 * together so one bulk payment file can be uploaded to the bank. Open while
 * it's being put together; sent once someone says it's at the bank (then it
 * can't change); paid when the bank paid it.
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $number
 * @property string $status
 * @property int $item_count
 * @property int $total_minor
 * @property string $currency
 * @property string $created_by
 * @property int $downloads
 * @property string|null $sent_by
 * @property Carbon|null $sent_at
 * @property string|null $paid_by
 * @property Carbon|null $paid_on
 * @property string|null $bank_reference
 * @property int $lock_version
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class PaymentBatch extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const OPEN = 'open';

    public const SENT = 'sent';

    public const PAID = 'paid';

    public const CANCELLED = 'cancelled';

    protected bool $companyScoped = true;

    protected $table = 'purchasing_payment_batches';

    protected $fillable = ['company_id', 'number', 'status', 'item_count', 'total_minor', 'currency', 'created_by', 'downloads', 'sent_by', 'sent_at', 'paid_by', 'paid_on', 'bank_reference', 'lock_version'];

    protected function casts(): array
    {
        return ['item_count' => 'integer', 'total_minor' => 'integer', 'downloads' => 'integer', 'sent_at' => 'datetime', 'paid_on' => 'date', 'lock_version' => 'integer'];
    }
}
