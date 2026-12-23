<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Something that happened to a request or an order, for its history.
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $subject_type
 * @property string $subject_id
 * @property string $kind
 * @property array<string, mixed> $detail
 * @property string|null $user_id
 * @property Carbon $at
 */
final class PurchaseEvent extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public $timestamps = false;

    protected bool $companyScoped = true;

    protected $table = 'purchasing_events';

    protected $fillable = ['company_id', 'subject_type', 'subject_id', 'kind', 'detail', 'user_id', 'at'];

    /** @param array<string, mixed> $detail */
    public static function log(string $companyId, string $type, string $id, string $kind, array $detail = [], ?string $userId = null): void
    {
        self::query()->create(['company_id' => $companyId, 'subject_type' => $type, 'subject_id' => $id, 'kind' => $kind, 'detail' => $detail,
            'user_id' => $userId, 'at' => Carbon::now()]);
    }

    protected function casts(): array
    {
        return ['detail' => 'array', 'at' => 'datetime'];
    }
}
