<?php

declare(strict_types=1);

namespace App\Modules\Hq\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A platform key set in the HQ console (ADR-0043). Encrypted at rest; never
 * returned to the browser, only "set" or "not set".
 *
 * @property string $key
 * @property string $value
 * @property string|null $updated_by
 * @property Carbon|null $updated_at
 */
final class PlatformSetting extends Model
{
    public const CREATED_AT = null;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $primaryKey = 'key';

    protected $table = 'hq_platform_settings';

    protected $fillable = ['key', 'value', 'updated_by'];

    protected $hidden = ['value'];

    protected function casts(): array
    {
        return ['value' => 'encrypted', 'updated_at' => 'datetime'];
    }
}
