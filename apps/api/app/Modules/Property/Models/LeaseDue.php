<?php

declare(strict_types=1);

namespace App\Modules\Property\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The next reminder date of a lease, read before a workspace is chosen (Sprint 28A).
 *
 * @property string $lease_id
 * @property string $group_id
 * @property string $remind_on
 */
final class LeaseDue extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $table = 'property_lease_due';

    protected $primaryKey = 'lease_id';

    protected $keyType = 'string';

    protected $fillable = ['lease_id', 'group_id', 'remind_on'];
}
