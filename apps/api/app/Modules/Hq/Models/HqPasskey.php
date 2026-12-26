<?php

declare(strict_types=1);

namespace App\Modules\Hq\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An HQ staff member's passkey (Sprint 54A-2). Platform data on the control
 * plane, not a customer's, so it has no tenant.
 *
 * @property string $id
 * @property string $hq_staff_id
 * @property string $name
 * @property string $credential_id
 * @property string $record
 * @property Carbon|null $last_used_at
 * @property Carbon $created_at
 */
final class HqPasskey extends Model
{
    use HasUuids;

    protected $table = 'hq_passkeys';

    protected $fillable = ['hq_staff_id', 'name', 'credential_id', 'record', 'last_used_at'];

    protected $hidden = ['record'];

    protected function casts(): array
    {
        return ['last_used_at' => 'datetime'];
    }
}
