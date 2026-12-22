<?php

declare(strict_types=1);

namespace App\Modules\Home\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Who gets a morning summary at which hour (ids and times only, no RLS).
 *
 * @property string $user_id
 * @property string $group_id
 * @property int $hour
 * @property Carbon|null $last_sent_on
 */
final class SummaryRoute extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $table = 'home_summary_routes';

    protected $primaryKey = 'user_id';

    protected $keyType = 'string';

    protected $fillable = ['user_id', 'group_id', 'hour', 'last_sent_on'];

    protected function casts(): array
    {
        return ['hour' => 'integer', 'last_sent_on' => 'date'];
    }
}
