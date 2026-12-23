<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A message about an order, between the company and the supplier.
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $order_id
 * @property string $from
 * @property string $author_name
 * @property string|null $user_id
 * @property string $body
 * @property Carbon $created_at
 */
final class OrderMessage extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public $timestamps = false;

    protected bool $companyScoped = true;

    protected $table = 'purchasing_order_messages';

    protected $fillable = ['company_id', 'order_id', 'from', 'author_name', 'user_id', 'body', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
