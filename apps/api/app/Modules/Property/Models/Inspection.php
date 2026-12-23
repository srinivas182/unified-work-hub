<?php

declare(strict_types=1);

namespace App\Modules\Property\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An ingoing or outgoing inspection, signed by both (Sprint 28A).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $lease_id
 * @property string $unit_id
 * @property string $kind
 * @property string|null $compared_with
 * @property list<array{name: string, items: list<array{name: string, condition: string|null, note: string|null, photos: list<string>}>}> $rooms
 * @property string $status
 * @property string|null $agent_name
 * @property string|null $agent_id
 * @property Carbon|null $agent_signed_at
 * @property string|null $tenant_name
 * @property string|null $tenant_signed_how
 * @property string|null $tenant_comment
 * @property Carbon|null $tenant_signed_at
 * @property string|null $token_hash
 * @property string|null $client_ref
 * @property string $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class Inspection extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected $table = 'property_inspections';

    protected $fillable = ['company_id', 'lease_id', 'unit_id', 'kind', 'compared_with', 'rooms', 'status', 'agent_name', 'agent_id', 'agent_signed_at', 'tenant_name', 'tenant_signed_how', 'tenant_comment', 'tenant_signed_at', 'token_hash', 'client_ref', 'created_by'];

    protected function casts(): array
    {
        return ['rooms' => 'array', 'agent_signed_at' => 'datetime', 'tenant_signed_at' => 'datetime'];
    }
}
