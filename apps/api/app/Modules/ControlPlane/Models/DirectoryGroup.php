<?php

declare(strict_types=1);

namespace App\Modules\ControlPlane\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $group_id
 * @property string $cell_id
 * @property string $slug
 * @property string $status
 */
final class DirectoryGroup extends Model
{
    protected $table = 'cp_groups';

    protected $primaryKey = 'group_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['group_id', 'cell_id', 'slug', 'status'];

    /** @return BelongsTo<Cell, $this> */
    public function cell(): BelongsTo
    {
        return $this->belongsTo(Cell::class);
    }

    /** @return HasMany<DirectoryHost, $this> */
    public function hosts(): HasMany
    {
        return $this->hasMany(DirectoryHost::class, 'group_id');
    }
}
