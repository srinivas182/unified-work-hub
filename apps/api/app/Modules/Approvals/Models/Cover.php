<?php

declare(strict_types=1);

namespace App\Modules\Approvals\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * "While I'm away, send my approvals to…" (Batch C, ADR-0171), for the whole group.
 *
 * @property string $id
 * @property string $group_id
 * @property string $user_id
 * @property string $cover_user_id
 * @property Carbon $starts_on
 * @property Carbon $ends_on
 * @property string|null $note
 * @property string $created_by
 * @property Carbon|null $cancelled_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class Cover extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'approval_covers';

    protected $fillable = ['user_id', 'cover_user_id', 'starts_on', 'ends_on', 'note', 'created_by', 'cancelled_at'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'cancelled_at' => 'datetime'];
    }
}
