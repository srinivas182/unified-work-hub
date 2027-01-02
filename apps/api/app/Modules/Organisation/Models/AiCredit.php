<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * A workspace's AI credits (R2, ADR-0168).
 *
 * @property string $group_id
 * @property string $month
 * @property int $used this month's credits used
 * @property int $bought bought credits left
 */
final class AiCredit extends Model
{
    use BelongsToTenant;

    public $incrementing = false;

    protected $table = 'organisation_ai_credits';

    protected $primaryKey = 'group_id';

    protected $keyType = 'string';

    protected $fillable = ['group_id', 'month', 'used', 'bought'];

    protected function casts(): array
    {
        return ['used' => 'integer', 'bought' => 'integer'];
    }
}
