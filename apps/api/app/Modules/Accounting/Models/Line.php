<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * One debit or credit in an entry (Sprint 32B).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $entry_id
 * @property string $account_id
 * @property Carbon $date
 * @property int $debit_minor
 * @property int $credit_minor
 * @property string|null $description
 * @property string|null $contact_type
 * @property string|null $contact_id
 * @property string|null $vat_code
 * @property int $position
 */
final class Line extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public $timestamps = false;

    protected $table = 'acc_lines';

    protected $fillable = ['company_id', 'entry_id', 'account_id', 'date', 'debit_minor', 'credit_minor', 'description', 'contact_type', 'contact_id', 'vat_code', 'position'];

    protected function casts(): array
    {
        return ['date' => 'date', 'debit_minor' => 'integer', 'credit_minor' => 'integer', 'position' => 'integer'];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }
}
