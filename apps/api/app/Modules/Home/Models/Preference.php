<?php

declare(strict_types=1);

namespace App\Modules\Home\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $user_id
 * @property string $group_id
 * @property bool $morning_summary
 * @property string $channel
 * @property int $hour
 * @property string|null $view
 * @property string $theme
 * @property string $language
 * @property list<string> $tours_done
 * @property array<string, list<string>> $dashboard_tiles
 */
final class Preference extends Model
{
    use BelongsToTenant;

    public $incrementing = false;

    protected $table = 'home_preferences';

    protected $primaryKey = 'user_id';

    protected $keyType = 'string';

    protected $fillable = ['user_id', 'morning_summary', 'channel', 'hour', 'view', 'theme', 'language', 'tours_done', 'dashboard_tiles'];

    protected function casts(): array
    {
        return ['morning_summary' => 'boolean', 'hour' => 'integer', 'tours_done' => 'array', 'dashboard_tiles' => 'array'];
    }
}
