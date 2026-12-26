<?php

declare(strict_types=1);

namespace App\Modules\Hq\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A launch check HQ confirms with evidence (Sprint 51, ADR-0144).
 *
 * @property string $key
 * @property bool $done
 * @property string|null $note
 * @property string|null $link
 * @property string|null $done_by
 * @property Carbon|null $done_at
 * @property Carbon|null $started_at
 */
final class LaunchCheck extends Model
{
    public $incrementing = false;

    protected $table = 'hq_launch_checks';

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    protected $fillable = ['key', 'done', 'note', 'link', 'done_by', 'done_at', 'started_at'];

    protected function casts(): array
    {
        return ['done' => 'boolean', 'done_at' => 'datetime', 'started_at' => 'datetime'];
    }
}
