<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * Sign-in rules for a group.
 *
 * @property string $group_id
 * @property bool $require_two_factor
 */
final class GroupPolicy extends Model
{
    use BelongsToTenant;

    protected $table = 'identity_group_policies';

    protected $primaryKey = 'group_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['require_two_factor'];

    protected function casts(): array
    {
        return ['require_two_factor' => 'boolean'];
    }
}
