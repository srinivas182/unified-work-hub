<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * "When a bank line says … put it to …" (Sprint 33B).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $name
 * @property string $contains
 * @property string $direction in|out|any
 * @property int|null $min_minor
 * @property int|null $max_minor
 * @property string $account_id
 * @property bool $vat
 * @property bool $auto
 * @property int $times_used
 * @property string|null $created_by
 */
final class BankRule extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'acc_bank_rules';

    protected $fillable = ['company_id', 'name', 'contains', 'direction', 'min_minor', 'max_minor', 'account_id', 'vat', 'auto', 'times_used', 'created_by'];

    protected function casts(): array
    {
        return ['min_minor' => 'integer', 'max_minor' => 'integer', 'vat' => 'boolean', 'auto' => 'boolean', 'times_used' => 'integer'];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }

    /** Does this rule fit a line? */
    public function fits(string $text, int $amountMinor): bool
    {
        if ($this->direction === 'in' && $amountMinor <= 0) {
            return false;
        }
        if ($this->direction === 'out' && $amountMinor >= 0) {
            return false;
        }
        $abs = abs($amountMinor);
        if (($this->min_minor !== null && $abs < $this->min_minor) || ($this->max_minor !== null && $abs > $this->max_minor)) {
            return false;
        }

        return mb_stripos($text, $this->contains) !== false;
    }
}
