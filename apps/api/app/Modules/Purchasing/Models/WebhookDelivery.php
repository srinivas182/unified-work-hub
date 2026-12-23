<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One signed update to a supplier's system and how sending it went.
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $connection_id
 * @property string $event
 * @property array<string, mixed> $payload
 * @property string $status
 * @property int $attempts
 * @property int|null $last_code
 * @property string|null $last_error
 * @property Carbon|null $delivered_at
 * @property Carbon $created_at
 */
final class WebhookDelivery extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected $table = 'purchasing_webhook_deliveries';

    protected $fillable = ['company_id', 'connection_id', 'event', 'payload', 'status', 'attempts', 'last_code', 'last_error', 'delivered_at'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'attempts' => 'integer', 'last_code' => 'integer', 'delivered_at' => 'datetime'];
    }
}
