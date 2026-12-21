<?php

declare(strict_types=1);

namespace App\Modules\Audit\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $group_id
 * @property int $retention_days
 */
final class AuditSetting extends Model
{
    use BelongsToTenant;

    protected $primaryKey = 'group_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['retention_days'];

    protected function casts(): array
    {
        return ['retention_days' => 'integer'];
    }
}
