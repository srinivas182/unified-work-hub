<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A workspace's package as HQ sent it (Sprint 29A).
 *
 * @property string $group_id
 * @property string $package_key
 * @property string $package_name
 * @property list<string> $modules
 * @property array{companies?: int|null, people?: int|null, email_daily_limit?: int|null, ai_credits?: int} $limits
 * @property string $status
 * @property Carbon|null $trial_ends_on
 * @property int $trial_days
 * @property list<array{key: string, name: string, modules: list<string>}> $offers
 * @property array<string, string> $module_trials
 */
final class Entitlement extends Model
{
    use BelongsToTenant;

    public $incrementing = false;

    protected $table = 'organisation_entitlements';

    protected $primaryKey = 'group_id';

    protected $keyType = 'string';

    protected $fillable = ['group_id', 'package_key', 'package_name', 'modules', 'limits', 'status', 'trial_ends_on', 'trial_days', 'offers', 'module_trials'];

    protected function casts(): array
    {
        return ['modules' => 'array', 'limits' => 'array', 'trial_ends_on' => 'date', 'trial_days' => 'integer', 'offers' => 'array', 'module_trials' => 'array'];
    }
}
