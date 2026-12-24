<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * One transaction on a bank statement (Sprint 33A).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $bank_account_id
 * @property string|null $import_id
 * @property Carbon $date
 * @property string $description
 * @property string|null $reference
 * @property int $amount_minor
 * @property int|null $balance_minor
 * @property string $fingerprint
 * @property string $status new|matched|ignored
 * @property string|null $entry_id
 * @property string|null $matched_by
 * @property Carbon|null $matched_at
 * @property string|null $note
 * @property string|null $match_type existing|invoice|supplier_invoice|account|rule|transfer
 * @property string|null $match_ref
 * @property string|null $transfer_line_id
 */
final class BankLine extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'acc_bank_lines';

    protected $fillable = ['company_id', 'bank_account_id', 'import_id', 'date', 'description', 'reference', 'amount_minor', 'balance_minor', 'fingerprint',
        'status', 'entry_id', 'matched_by', 'matched_at', 'note', 'match_type', 'match_ref', 'transfer_line_id'];

    protected function casts(): array
    {
        return ['date' => 'date', 'amount_minor' => 'integer', 'balance_minor' => 'integer', 'matched_at' => 'datetime'];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }
}
