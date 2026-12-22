<?php

declare(strict_types=1);

namespace App\Modules\Routing\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $group_id
 * @property bool $auto_route
 * @property bool $known_clients_first
 * @property int $triage_minutes
 */
final class RoutingSettings extends Model
{
    use BelongsToTenant;

    public $incrementing = false;

    protected $table = 'routing_settings';

    protected $primaryKey = 'group_id';

    protected $keyType = 'string';

    protected $fillable = ['auto_route', 'known_clients_first', 'triage_minutes'];

    protected $attributes = ['auto_route' => true, 'known_clients_first' => true, 'triage_minutes' => 60];

    protected function casts(): array
    {
        return ['auto_route' => 'boolean', 'known_clients_first' => 'boolean', 'triage_minutes' => 'integer'];
    }
}
