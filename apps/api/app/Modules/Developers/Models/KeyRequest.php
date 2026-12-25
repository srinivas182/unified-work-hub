<?php

declare(strict_types=1);

namespace App\Modules\Developers\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One request made with an API key (Sprint 45B): route, answer, time; no bodies.
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $key_id
 * @property string $method
 * @property string $route
 * @property int $status
 * @property Carbon $created_at
 */
final class KeyRequest extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'api_key_requests';

    protected $fillable = ['company_id', 'key_id', 'method', 'route', 'status'];

    protected function casts(): array
    {
        return ['status' => 'integer'];
    }
}
