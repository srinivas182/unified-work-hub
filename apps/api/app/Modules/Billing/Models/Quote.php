<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A quote (Sprint 22A). Totals are worked out on the server from the lines.
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $number
 * @property string $status draft | awaiting_approval | approved | sent | accepted | declined
 * @property string|null $client_id
 * @property string|null $deal_id
 * @property array<string, string|null> $bill_to
 * @property string|null $title
 * @property Carbon $issued_on
 * @property Carbon|null $valid_until
 * @property bool $prices_include_vat
 * @property bool $vat_registered
 * @property string $currency
 * @property string|null $notes
 * @property string|null $terms
 * @property int $subtotal_minor
 * @property int $vat_minor
 * @property int $total_minor
 * @property int $lock_version
 * @property string|null $approval_request_id
 * @property Carbon|null $sent_at
 * @property string|null $sent_via
 * @property Carbon|null $viewed_at
 * @property Carbon|null $answered_at
 * @property string|null $answered_by
 * @property string|null $answered_via
 * @property string|null $answered_ip
 * @property string|null $signature
 * @property string|null $decline_reason
 * @property string|null $invoice_id
 * @property string|null $created_by
 * @property string|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, QuoteLine> $lines
 */
final class Quote extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const DRAFT = 'draft';

    public const AWAITING_APPROVAL = 'awaiting_approval';

    public const APPROVED = 'approved';

    public const SENT = 'sent';

    public const ACCEPTED = 'accepted';

    public const DECLINED = 'declined';

    public const STATUSES = [self::DRAFT, self::AWAITING_APPROVAL, self::APPROVED, self::SENT, self::ACCEPTED, self::DECLINED];

    protected bool $companyScoped = true;

    protected $table = 'billing_quotes';

    protected $fillable = ['company_id', 'number', 'status', 'client_id', 'deal_id', 'bill_to', 'title', 'issued_on', 'valid_until', 'prices_include_vat',
        'vat_registered', 'currency', 'notes', 'terms', 'subtotal_minor', 'vat_minor', 'total_minor', 'lock_version', 'created_by', 'updated_by',
        'approval_request_id', 'sent_at', 'sent_via', 'viewed_at', 'answered_at', 'answered_by', 'answered_via', 'answered_ip', 'signature', 'decline_reason', 'invoice_id'];

    protected function casts(): array
    {
        return ['bill_to' => 'array', 'issued_on' => 'date', 'valid_until' => 'date', 'prices_include_vat' => 'boolean', 'vat_registered' => 'boolean',
            'subtotal_minor' => 'integer', 'vat_minor' => 'integer', 'total_minor' => 'integer', 'lock_version' => 'integer',
            'sent_at' => 'datetime', 'viewed_at' => 'datetime', 'answered_at' => 'datetime'];
    }

    /** Past its "valid until" date while still waiting for the client's answer. */
    public function isExpired(?Carbon $today = null): bool
    {
        $today ??= Carbon::parse(Carbon::now((string) config('uwh.billing.timezone', 'Africa/Johannesburg'))->toDateString(), 'UTC');

        return $this->status === self::SENT && $this->valid_until !== null && $this->valid_until->lt($today);
    }

    /** @return HasMany<QuoteLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(QuoteLine::class)->orderBy('position');
    }
}
