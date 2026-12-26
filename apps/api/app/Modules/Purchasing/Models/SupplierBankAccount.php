<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Models;

use App\Support\Security\TenantEncrypted;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A supplier's bank account. A new one stays pending until a second person
 * phones the supplier on the number already on file (Sprint 23D). The
 * account number is encrypted; screens show the last four digits.
 *
 * @property string $id
 * @property string $group_id
 * @property string $supplier_id
 * @property string $status
 * @property string $bank
 * @property string $account_holder
 * @property string $account_number
 * @property string $account_last4
 * @property string|null $branch_code
 * @property string|null $account_type
 * @property string $requested_via
 * @property string|null $requested_by
 * @property string|null $requested_by_name
 * @property string|null $letter_document_id
 * @property string|null $decided_by
 * @property Carbon|null $decided_at
 * @property string|null $called_number
 * @property string|null $call_note
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class SupplierBankAccount extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const PENDING = 'pending';

    public const VERIFIED = 'verified';

    public const REJECTED = 'rejected';

    public const REPLACED = 'replaced';

    protected $table = 'purchasing_supplier_bank_accounts';

    protected $fillable = ['supplier_id', 'status', 'bank', 'account_holder', 'account_number', 'account_last4', 'branch_code', 'account_type', 'requested_via',
        'requested_by', 'requested_by_name', 'letter_document_id', 'decided_by', 'decided_at', 'called_number', 'call_note'];

    protected $hidden = ['account_number'];

    protected function casts(): array
    {
        return ['account_number' => TenantEncrypted::class, 'decided_at' => 'datetime'];
    }
}
