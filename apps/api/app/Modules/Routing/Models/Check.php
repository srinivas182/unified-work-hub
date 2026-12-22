<?php

declare(strict_types=1);

namespace App\Modules\Routing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * When the scheduler should look at a request waiting in triage (ids and times only, no RLS).
 *
 * @property string $request_id
 * @property string $group_id
 * @property Carbon $check_at
 */
final class Check extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $table = 'routing_checks';

    protected $primaryKey = 'request_id';

    protected $keyType = 'string';

    protected $fillable = ['request_id', 'group_id', 'check_at'];

    protected function casts(): array
    {
        return ['check_at' => 'datetime'];
    }
}
