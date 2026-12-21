<?php

declare(strict_types=1);

namespace App\Modules\ControlPlane\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A keyed hash of an email address or cell number, pointing at a group.
 *
 * @property int $id
 * @property string $identifier_hash
 * @property string $group_id
 */
final class FinderEntry extends Model
{
    protected $table = 'cp_finder_entries';

    protected $fillable = ['identifier_hash', 'group_id'];
}
