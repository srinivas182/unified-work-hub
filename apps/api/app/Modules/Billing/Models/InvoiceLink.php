<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A link to an invoice the client opens to see and pay it (Sprint 22D). Only the token's hash is kept.
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $invoice_id
 * @property string $token_hash
 * @property string $channel
 * @property string|null $recipient
 * @property string|null $created_by
 * @property int $views
 * @property Carbon|null $last_viewed_at
 */
final class InvoiceLink extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const UPDATED_AT = null;

    protected bool $companyScoped = true;

    protected $table = 'billing_invoice_links';

    protected $fillable = ['company_id', 'invoice_id', 'token_hash', 'channel', 'recipient', 'created_by', 'views', 'last_viewed_at'];

    protected function casts(): array
    {
        return ['views' => 'integer', 'last_viewed_at' => 'datetime'];
    }
}
