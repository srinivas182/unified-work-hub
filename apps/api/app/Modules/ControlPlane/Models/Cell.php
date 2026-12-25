<?php

declare(strict_types=1);

namespace App\Modules\ControlPlane\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $key
 * @property string $region
 * @property string $origin_url
 * @property string $signing_key
 * @property string $status
 * @property bool $accepts_new_groups
 * @property string $kind
 * @property string|null $dedicated_group_id
 * @property string|null $size
 * @property list<array{step: string, status: string, detail: string|null, at: string}> $steps
 * @property string|null $provision_ticket_hash
 * @property Carbon|null $provision_ticket_expires_at
 * @property Carbon|null $secret_collected_at
 * @property Carbon|null $ready_at
 * @property Carbon|null $failed_at
 * @property string|null $requested_by
 * @property Carbon|null $created_at
 */
final class Cell extends Model
{
    use HasUuids;

    protected $table = 'cp_cells';

    /** Steps the provisioning pipeline reports, in order (ADR-0133). */
    public const STEPS = ['infrastructure', 'secrets', 'deploy', 'migrate', 'health'];

    /** @var array<string, mixed> */
    protected $attributes = ['kind' => 'shared', 'steps' => '[]'];

    protected $fillable = ['key', 'region', 'origin_url', 'signing_key', 'status', 'accepts_new_groups', 'kind', 'dedicated_group_id', 'size', 'steps', 'requested_by'];

    protected $hidden = ['signing_key', 'provision_ticket_hash'];

    protected function casts(): array
    {
        return ['signing_key' => 'encrypted', 'accepts_new_groups' => 'boolean', 'steps' => 'array', 'provision_ticket_expires_at' => 'datetime',
            'secret_collected_at' => 'datetime', 'ready_at' => 'datetime', 'failed_at' => 'datetime'];
    }
}
