<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * When a repeat schedule next makes an invoice (ids and a date only, no
 * row-level security), so the scheduler knows which workspaces to wake.
 *
 * @property string $recurring_id
 * @property string $group_id
 * @property Carbon $next_on
 */
final class RecurringDue extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $primaryKey = 'recurring_id';

    protected $table = 'billing_recurring_due';

    protected $fillable = ['recurring_id', 'group_id', 'next_on'];

    protected function casts(): array
    {
        return ['next_on' => 'date'];
    }
}
