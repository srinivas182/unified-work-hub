<?php

declare(strict_types=1);

namespace App\Modules\ControlPlane\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $host
 * @property string $group_id
 * @property string|null $provider_id
 * @property string $status
 * @property list<array{type: string, name: string, value: string, purpose: string}>|null $dns_records
 * @property string|null $failure_reason
 */
final class CustomHostname extends Model
{
    protected $table = 'cp_custom_hostnames';

    protected $primaryKey = 'host';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['host', 'group_id', 'provider_id', 'status', 'dns_records', 'failure_reason'];

    protected function casts(): array
    {
        return ['dns_records' => 'array'];
    }

    /** @return array<string, mixed> */
    public function toState(): array
    {
        return [
            'status' => $this->status,
            'provider_id' => $this->provider_id,
            'dns_records' => $this->dns_records ?? [],
            'failure_reason' => $this->failure_reason,
        ];
    }
}
