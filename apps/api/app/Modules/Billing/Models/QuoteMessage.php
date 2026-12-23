<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A question or answer on a quote, between the client and the company (Sprint 23C).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $quote_id
 * @property string $from
 * @property string $author_name
 * @property string|null $user_id
 * @property string $body
 * @property Carbon $created_at
 */
final class QuoteMessage extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public $timestamps = false;

    protected bool $companyScoped = true;

    protected $table = 'billing_quote_messages';

    protected $fillable = ['company_id', 'quote_id', 'from', 'author_name', 'user_id', 'body', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    /** @return list<array{from: string, author: string, body: string, at: string}> */
    public static function thread(string $quoteId): array
    {
        return array_values(self::query()->where('quote_id', $quoteId)->orderBy('created_at')->get()
            ->map(fn (self $m): array => ['from' => $m->from, 'author' => $m->author_name, 'body' => $m->body, 'at' => $m->created_at->toIso8601String()])->all());
    }
}
