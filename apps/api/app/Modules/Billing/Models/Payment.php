<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Money received against an invoice: online, or recorded by hand (Sprint 22D).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $invoice_id
 * @property int $amount_minor
 * @property string $method paystack | payfast | eft | cash | card | other
 * @property string|null $reference
 * @property Carbon $received_on
 * @property string|null $attempt_id
 * @property string|null $recorded_by
 * @property string|null $note
 * @property Carbon|null $created_at
 */
final class Payment extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const UPDATED_AT = null;

    protected bool $companyScoped = true;

    protected $table = 'billing_payments';

    protected $fillable = ['company_id', 'invoice_id', 'amount_minor', 'method', 'reference', 'received_on', 'attempt_id', 'recorded_by', 'note'];

    protected function casts(): array
    {
        return ['amount_minor' => 'integer', 'received_on' => 'date'];
    }
}
