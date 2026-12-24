<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * A real bank account behind a bank account in the chart (Sprint 33A).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $account_id
 * @property string $bank
 * @property string $name
 * @property string|null $number_last4
 */
final class BankAccount extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const BANKS = [
        'fnb' => 'FNB', 'absa' => 'Absa', 'standard' => 'Standard Bank', 'nedbank' => 'Nedbank', 'capitec' => 'Capitec',
        'investec' => 'Investec', 'tyme' => 'TymeBank', 'discovery' => 'Discovery Bank', 'other' => 'Other bank',
    ];

    protected $table = 'acc_bank_accounts';

    protected $fillable = ['company_id', 'account_id', 'bank', 'name', 'number_last4'];

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }
}
