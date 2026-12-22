<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * When a deal's follow-up is due (ids and times only, no row-level security),
 * so the scheduler knows which workspaces to wake.
 *
 * @property string $deal_id
 * @property string $group_id
 * @property Carbon $remind_at
 */
final class ReminderDue extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $primaryKey = 'deal_id';

    protected $table = 'sales_reminders_due';

    protected $fillable = ['deal_id', 'group_id', 'remind_at'];

    protected function casts(): array
    {
        return ['remind_at' => 'datetime'];
    }

    /** Keeps the due time in step with the deal's stage. */
    public static function track(Deal $deal, ?Stage $stage): void
    {
        if ($deal->status !== 'open' || $deal->owner_id === null || $stage?->remind_after_days === null) {
            self::query()->whereKey($deal->id)->delete();

            return;
        }
        self::query()->updateOrCreate(['deal_id' => $deal->id], ['group_id' => $deal->group_id, 'remind_at' => $deal->stage_entered_at->copy()->addDays($stage->remind_after_days)]);
    }
}
