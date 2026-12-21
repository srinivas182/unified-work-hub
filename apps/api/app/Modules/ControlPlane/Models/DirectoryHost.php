<?php

declare(strict_types=1);

namespace App\Modules\ControlPlane\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $host
 * @property string $group_id
 * @property bool $is_primary
 * @property Carbon|null $published_at
 */
final class DirectoryHost extends Model
{
    protected $table = 'cp_hosts';

    protected $primaryKey = 'host';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['host', 'group_id', 'is_primary', 'published_at'];

    protected function casts(): array
    {
        return ['is_primary' => 'boolean', 'published_at' => 'datetime'];
    }

    /** @return BelongsTo<DirectoryGroup, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(DirectoryGroup::class, 'group_id');
    }
}
