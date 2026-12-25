<?php

declare(strict_types=1);

namespace App\Modules\Developers\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Where a company's events are sent, signed (Sprint 45B, ADR-0128).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $url
 * @property string|null $description
 * @property list<string> $events
 * @property string $secret_enc
 * @property string|null $old_secret_enc
 * @property Carbon|null $old_secret_until
 * @property bool $active
 * @property int $failures
 * @property string|null $paused_reason
 * @property string|null $created_by
 * @property Carbon $created_at
 */
final class WebhookEndpoint extends Model
{
    use BelongsToTenant;
    use HasUuids;

    /** @var array<string, mixed> */
    protected $attributes = ['events' => '[]', 'active' => true, 'failures' => 0];

    protected $fillable = ['company_id', 'url', 'description', 'events', 'secret_enc', 'old_secret_enc', 'old_secret_until', 'active', 'failures', 'paused_reason', 'created_by'];

    protected $hidden = ['secret_enc', 'old_secret_enc'];

    protected function casts(): array
    {
        return ['events' => 'array', 'old_secret_until' => 'datetime', 'active' => 'boolean', 'failures' => 'integer'];
    }
}
