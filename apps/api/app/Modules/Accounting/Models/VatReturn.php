<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A VAT201 return marked as submitted (Sprint 34B).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property Carbon $period_from
 * @property Carbon $period_to
 * @property array<string, int> $fields
 * @property int $payable_minor
 * @property string|null $entry_id
 * @property string|null $reference
 * @property string $submitted_by
 * @property Carbon $submitted_at
 */
final class VatReturn extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'acc_vat_returns';

    protected $fillable = ['company_id', 'period_from', 'period_to', 'fields', 'payable_minor', 'entry_id', 'reference', 'submitted_by', 'submitted_at'];

    protected function casts(): array
    {
        return ['period_from' => 'date', 'period_to' => 'date', 'fields' => 'array', 'payable_minor' => 'integer', 'submitted_at' => 'datetime'];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }
}
