<?php

declare(strict_types=1);

namespace App\Modules\Clients\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Something that happened with a client: a note, call, visit or meeting (Sprint 21B).
 *
 * @property string $id
 * @property string $group_id
 * @property string $client_id
 * @property string|null $company_id
 * @property string $kind
 * @property string $body
 * @property Carbon $happened_at
 * @property string $created_by
 * @property Carbon|null $created_at
 */
final class ClientActivity extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const KINDS = ['note', 'call', 'visit', 'meeting'];

    protected $table = 'client_activities';

    protected $fillable = ['client_id', 'company_id', 'kind', 'body', 'happened_at', 'created_by'];

    protected function casts(): array
    {
        return ['happened_at' => 'datetime'];
    }
}
