<?php

declare(strict_types=1);

namespace App\Modules\Setup\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What a workspace told us when it signed up, and the getting-started tips
 * already sent (Sprint 29B).
 *
 * @property string $group_id
 * @property string|null $description
 * @property string|null $phone
 * @property string $method
 * @property Carbon $signed_up_at
 * @property array<string, string> $nudges tip key => when it went out
 * @property bool $tips_off
 */
final class Onboarding extends Model
{
    use BelongsToTenant;

    public $incrementing = false;

    protected $table = 'setup_onboarding';

    protected $primaryKey = 'group_id';

    protected $keyType = 'string';

    protected $fillable = ['description', 'phone', 'method', 'signed_up_at', 'nudges', 'tips_off'];

    protected $hidden = ['phone'];

    protected function casts(): array
    {
        return ['signed_up_at' => 'datetime', 'nudges' => 'array', 'tips_off' => 'boolean'];
    }
}
