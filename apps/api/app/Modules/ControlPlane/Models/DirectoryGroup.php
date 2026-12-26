<?php

declare(strict_types=1);

namespace App\Modules\ControlPlane\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property string $group_id
 * @property string $cell_id
 * @property string $slug
 * @property string $status
 * @property string $stage
 * @property Carbon|null $went_live_at
 * @property string|null $name
 * @property int $paid_seats
 * @property int $guests
 * @property int $companies
 * @property string|null $referral_code
 * @property Carbon|null $usage_reported_at
 * @property Carbon|null $created_at
 */
final class DirectoryGroup extends Model
{
    protected $table = 'cp_groups';

    protected $primaryKey = 'group_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['group_id', 'cell_id', 'slug', 'status', 'name', 'companies', 'referral_code'];

    protected function casts(): array
    {
        return ['paid_seats' => 'integer', 'guests' => 'integer', 'companies' => 'integer', 'usage_reported_at' => 'datetime', 'went_live_at' => 'datetime'];
    }

    /** @return BelongsTo<Cell, $this> */
    public function cell(): BelongsTo
    {
        return $this->belongsTo(Cell::class);
    }

    /** @return HasOne<DirectoryHost, $this> */
    public function primaryHost(): HasOne
    {
        return $this->hasOne(DirectoryHost::class, 'group_id')->where('is_primary', true);
    }

    /** @return HasMany<DirectoryHost, $this> */
    public function hosts(): HasMany
    {
        return $this->hasMany(DirectoryHost::class, 'group_id');
    }
}
