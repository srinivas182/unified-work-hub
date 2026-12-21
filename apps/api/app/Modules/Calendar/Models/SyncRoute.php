<?php

declare(strict_types=1);

namespace App\Modules\Calendar\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Lets the scheduler find calendar connections without a workspace
 * context. Ids only; outside row-level security on purpose.
 *
 * @property string $connection_id
 * @property string $group_id
 * @property string $user_id
 */
final class SyncRoute extends Model
{
    public $incrementing = false;

    protected $primaryKey = 'connection_id';

    protected $keyType = 'string';

    protected $table = 'calendar_sync_routes';

    protected $fillable = ['connection_id', 'group_id', 'user_id'];
}
