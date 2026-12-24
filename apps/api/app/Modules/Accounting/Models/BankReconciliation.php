<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A month of a bank account reconciled and signed off (Sprint 33C).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $bank_account_id
 * @property Carbon $month_end
 * @property int $statement_balance_minor
 * @property int $books_balance_minor
 * @property int $unpresented_minor
 * @property int $matched
 * @property int $auto_matched
 * @property string $signed_by
 * @property Carbon $signed_at
 * @property string|null $note
 */
final class BankReconciliation extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'acc_bank_reconciliations';

    protected $fillable = ['company_id', 'bank_account_id', 'month_end', 'statement_balance_minor', 'books_balance_minor', 'unpresented_minor', 'matched', 'auto_matched', 'signed_by', 'signed_at', 'note'];

    protected function casts(): array
    {
        return ['month_end' => 'date', 'signed_at' => 'datetime', 'statement_balance_minor' => 'integer', 'books_balance_minor' => 'integer', 'unpresented_minor' => 'integer',
            'matched' => 'integer', 'auto_matched' => 'integer'];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }
}
