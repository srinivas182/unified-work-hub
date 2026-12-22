<?php

declare(strict_types=1);

namespace App\Modules\Routing\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * Whose turn is next, for sharing work out in turns.
 *
 * @property string $group_id
 * @property string $key
 * @property int $position
 */
final class Turn extends Model
{
    use BelongsToTenant;

    public $incrementing = false;

    public $timestamps = false;

    protected $table = 'routing_turns';

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    protected $fillable = ['key', 'position'];

    protected function casts(): array
    {
        return ['position' => 'integer'];
    }
}
