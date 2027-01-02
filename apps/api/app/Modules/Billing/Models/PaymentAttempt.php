<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One try at paying an invoice online (Sprint 22D).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $invoice_id
 * @property string $provider
 * @property string $reference
 * @property int $amount_minor
 * @property string $status pending | paid | failed | mismatch | expired
 * @property string|null $provider_reference
 * @property string|null $payer_email
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class PaymentAttempt extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected $table = 'billing_payment_attempts';

    protected $fillable = ['company_id', 'invoice_id', 'provider', 'reference', 'amount_minor', 'status', 'provider_reference', 'payer_email'];

    protected function casts(): array
    {
        return ['amount_minor' => 'integer'];
    }
}
