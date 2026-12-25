<?php

declare(strict_types=1);

namespace App\Modules\Compliance\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * When the morning run should look at a checklist or certificate (no RLS: read before a workspace is chosen).
 *
 * @property string $item_id
 * @property string $group_id
 * @property string $remind_on
 */
final class Due extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $table = 'compliance_due';

    protected $primaryKey = 'item_id';

    protected $keyType = 'string';

    protected $fillable = ['item_id', 'group_id', 'remind_on'];
}
