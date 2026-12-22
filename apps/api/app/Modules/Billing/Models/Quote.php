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
 * @property string $status draft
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

    protected bool $companyScoped = true;

    protected $table = 'billing_quotes';

    protected $fillable = ['company_id', 'number', 'status', 'client_id', 'deal_id', 'bill_to', 'title', 'issued_on', 'valid_until', 'prices_include_vat',
        'vat_registered', 'currency', 'notes', 'terms', 'subtotal_minor', 'vat_minor', 'total_minor', 'lock_version', 'created_by', 'updated_by'];

    protected function casts(): array
    {
        return ['bill_to' => 'array', 'issued_on' => 'date', 'valid_until' => 'date', 'prices_include_vat' => 'boolean', 'vat_registered' => 'boolean',
            'subtotal_minor' => 'integer', 'vat_minor' => 'integer', 'total_minor' => 'integer', 'lock_version' => 'integer'];
    }

    /** @return HasMany<QuoteLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(QuoteLine::class)->orderBy('position');
    }
}
