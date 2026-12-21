<?php

declare(strict_types=1);

namespace App\Modules\Calendar\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $connection_id
 * @property string|null $event_id
 * @property string|null $job_id
 * @property string $external_id
 * @property string|null $fingerprint
 */
final class CalendarLink extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'calendar_links';

    protected $fillable = ['connection_id', 'event_id', 'job_id', 'external_id', 'fingerprint'];
}
