<?php

declare(strict_types=1);

namespace App\Modules\ControlPlane\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $key
 * @property string $region
 * @property string $origin_url
 * @property string $signing_key
 * @property string $status
 * @property bool $accepts_new_groups
 */
final class Cell extends Model
{
    use HasUuids;

    protected $table = 'cp_cells';

    protected $fillable = ['key', 'region', 'origin_url', 'signing_key', 'status', 'accepts_new_groups'];

    protected $hidden = ['signing_key'];

    protected function casts(): array
    {
        return ['signing_key' => 'encrypted', 'accepts_new_groups' => 'boolean'];
    }
}
