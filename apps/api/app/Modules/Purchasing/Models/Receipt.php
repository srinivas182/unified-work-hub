<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Goods that arrived against a purchase order (a goods received note).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $order_id
 * @property string $number
 * @property Carbon $received_on
 * @property string|null $note
 * @property int $value_minor
 * @property string $received_by
 * @property Carbon $created_at
 */
final class Receipt extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public $timestamps = false;

    protected bool $companyScoped = true;

    protected $table = 'purchasing_receipts';

    protected $fillable = ['company_id', 'order_id', 'number', 'received_on', 'note', 'value_minor', 'received_by', 'created_at'];

    protected function casts(): array
    {
        return ['received_on' => 'date', 'value_minor' => 'integer', 'created_at' => 'datetime'];
    }
}
