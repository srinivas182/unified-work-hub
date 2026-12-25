<?php

declare(strict_types=1);

namespace App\Modules\Contracts\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * When a contract next needs looking at, across workspaces: ids and dates only (Sprint 43B).
 *
 * @property string $item_id
 * @property string $group_id
 * @property Carbon $remind_on
 */
final class Due extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $table = 'contracts_due';

    protected $primaryKey = 'item_id';

    protected $keyType = 'string';

    protected $fillable = ['item_id', 'group_id', 'remind_on'];

    protected function casts(): array
    {
        return ['remind_on' => 'date'];
    }
}
