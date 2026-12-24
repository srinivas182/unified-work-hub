<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * One statement brought in (Sprint 33A).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $bank_account_id
 * @property string $source csv|ofx|feed
 * @property string|null $file_name
 * @property int $added
 * @property int $duplicates
 * @property Carbon|null $date_from
 * @property Carbon|null $date_to
 * @property string|null $created_by
 * @property Carbon $created_at
 */
final class BankImport extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'acc_bank_imports';

    protected $fillable = ['company_id', 'bank_account_id', 'source', 'file_name', 'added', 'duplicates', 'date_from', 'date_to', 'created_by'];

    protected function casts(): array
    {
        return ['added' => 'integer', 'duplicates' => 'integer', 'date_from' => 'date', 'date_to' => 'date'];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }
}
