<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Something that happened to a quote: sent for approval, approved, sent,
 * opened, accepted, declined (Sprint 22B).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $quote_id
 * @property string $kind
 * @property array<string, mixed> $detail
 * @property string|null $user_id
 * @property string|null $client_name
 * @property Carbon $at
 */
final class QuoteEvent extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public $timestamps = false;

    protected bool $companyScoped = true;

    protected $table = 'billing_quote_events';

    protected $fillable = ['company_id', 'quote_id', 'kind', 'detail', 'user_id', 'client_name', 'at'];

    protected function casts(): array
    {
        return ['detail' => 'array', 'at' => 'datetime'];
    }

    /** @param array<string, mixed> $detail */
    public static function log(Quote $quote, string $kind, array $detail = [], ?string $userId = null, ?string $clientName = null): void
    {
        self::query()->create(['company_id' => $quote->company_id, 'quote_id' => $quote->id, 'kind' => $kind, 'detail' => $detail,
            'user_id' => $userId, 'client_name' => $clientName, 'at' => Carbon::now()]);
    }
}
