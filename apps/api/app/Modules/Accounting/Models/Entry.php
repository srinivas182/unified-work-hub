<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A journal entry in the general ledger (Sprint 32B). Only ever added to.
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $number
 * @property Carbon $date
 * @property string $kind manual|opening|invoice|credit_note|payment|supplier_invoice|supplier_payment|bank|transfer|vat_return|reversal
 * @property string|null $source_type
 * @property string|null $source_id
 * @property string $memo
 * @property string|null $reverses_id
 * @property string|null $reversed_by_id
 * @property int $total_minor
 * @property string|null $posted_by
 * @property Carbon $created_at
 * @property-read Collection<int, Line> $lines
 */
final class Entry extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const UPDATED_AT = null;

    /** Kinds people post by hand; the rest come from other modules. */
    public const MANUAL_KINDS = ['manual', 'opening', 'payroll_import']; // payroll brought in from elsewhere can be reversed and brought in again

    protected $table = 'acc_entries';

    protected $fillable = ['company_id', 'number', 'date', 'kind', 'source_type', 'source_id', 'memo', 'reverses_id', 'reversed_by_id', 'total_minor', 'posted_by'];

    protected function casts(): array
    {
        return ['date' => 'date', 'total_minor' => 'integer'];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }

    /** @return HasMany<Line, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(Line::class, 'entry_id')->orderBy('position');
    }
}
