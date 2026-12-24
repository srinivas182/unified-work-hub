<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Where an item's income, a supplier's costs or a payment method's money lands (Sprint 32C).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $kind item|supplier|payment_method
 * @property string $ref
 * @property string $account_id
 */
final class Mapping extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const KINDS = ['item', 'supplier', 'payment_method'];

    protected $table = 'acc_mappings';

    protected $fillable = ['company_id', 'kind', 'ref', 'account_id'];

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }
}
