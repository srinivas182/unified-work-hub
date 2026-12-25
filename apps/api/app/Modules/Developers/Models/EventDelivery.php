<?php

declare(strict_types=1);

namespace App\Modules\Developers\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One event sent (or being sent) to one webhook (Sprint 45B).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $endpoint_id
 * @property string $event
 * @property array<string, mixed> $payload
 * @property string $status
 * @property int $attempts
 * @property int|null $last_code
 * @property string|null $last_error
 * @property Carbon|null $delivered_at
 * @property Carbon $created_at
 */
final class EventDelivery extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'webhook_event_deliveries';

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'pending', 'attempts' => 0];

    protected $fillable = ['company_id', 'endpoint_id', 'event', 'payload', 'status', 'attempts', 'last_code', 'last_error', 'delivered_at'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'attempts' => 'integer', 'last_code' => 'integer', 'delivered_at' => 'datetime'];
    }
}
