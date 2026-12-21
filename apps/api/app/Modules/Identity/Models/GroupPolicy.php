<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Sign-in rules for a group.
 *
 * @property string $group_id
 * @property bool $require_two_factor
 * @property int $two_factor_grace_days
 * @property Carbon|null $two_factor_required_at
 */
final class GroupPolicy extends Model
{
    use BelongsToTenant;

    protected $table = 'identity_group_policies';

    protected $primaryKey = 'group_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['require_two_factor', 'two_factor_grace_days', 'two_factor_required_at'];

    protected function casts(): array
    {
        return ['require_two_factor' => 'boolean', 'two_factor_grace_days' => 'integer', 'two_factor_required_at' => 'datetime'];
    }
}
