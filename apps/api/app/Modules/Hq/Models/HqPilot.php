<?php

declare(strict_types=1);

namespace App\Modules\Hq\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A customer in the pilot (Sprint 49B, ADR-0142).
 *
 * @property string $group_id
 * @property Carbon $started_on
 * @property string|null $contact
 * @property string $added_by
 */
final class HqPilot extends Model
{
    public $incrementing = false;

    protected $table = 'hq_pilots';

    protected $primaryKey = 'group_id';

    protected $keyType = 'string';

    protected $fillable = ['group_id', 'started_on', 'contact', 'added_by'];

    protected function casts(): array
    {
        return ['started_on' => 'date'];
    }
}
