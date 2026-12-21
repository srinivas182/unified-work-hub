<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A business inside a group.
 *
 * @property string $id
 * @property string $group_id
 * @property string $name
 * @property string|null $legal_name
 */
final class Company extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $fillable = ['name', 'legal_name'];
}
