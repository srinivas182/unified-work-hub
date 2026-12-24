<?php

declare(strict_types=1);

namespace App\Modules\Credits\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * One line in a wallet's record (Sprint 29D): a top-up, a charge, a free
 * service reply, or credit moved between companies.
 *
 * @property string $id
 * @property string $group_id
 * @property string|null $company_id
 * @property string $wallet_id
 * @property string $kind
 * @property string|null $category
 * @property string|null $market
 * @property string|null $phone_number_id
 * @property int $amount_minor
 * @property int $balance_after_minor
 * @property string $reference
 * @property string|null $note
 * @property Carbon $created_at
 */
final class Entry extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected bool $groupWideRows = true;

    public const UPDATED_AT = null;

    protected $table = 'credits_entries';

    protected $fillable = ['company_id', 'wallet_id', 'kind', 'category', 'market', 'phone_number_id', 'amount_minor', 'balance_after_minor', 'reference', 'note'];

    protected function casts(): array
    {
        return ['amount_minor' => 'integer', 'balance_after_minor' => 'integer', 'created_at' => 'datetime'];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }
}
