<?php

declare(strict_types=1);

namespace App\Modules\Hq\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A feature switched on or off for one customer, regardless of their package.
 *
 * @property int $id
 * @property string $group_id
 * @property string $feature
 * @property bool $enabled
 * @property string|null $set_by
 */
final class FeatureOverride extends Model
{
    protected $table = 'hq_feature_overrides';

    protected $fillable = ['group_id', 'feature', 'enabled', 'set_by'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean'];
    }
}
