<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * When an invoice's next payment reminder is due (ids and times only, no
 * row-level security), so the scheduler knows which workspaces to wake.
 *
 * @property string $invoice_id
 * @property string $group_id
 * @property Carbon $remind_at
 */
final class ReminderDue extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $primaryKey = 'invoice_id';

    protected $table = 'billing_reminders_due';

    protected $fillable = ['invoice_id', 'group_id', 'remind_at'];

    protected function casts(): array
    {
        return ['remind_at' => 'datetime'];
    }
}
