<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One date of a repeat schedule that was made (Batch C). Unique per schedule
 * and date, so a second run of the scheduler never makes it twice.
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $recurring_id
 * @property Carbon $period_on
 * @property string|null $invoice_id
 * @property string $outcome issued | draft | failed
 * @property string|null $note
 * @property Carbon|null $created_at
 */
final class RecurringRun extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const UPDATED_AT = null;

    protected bool $companyScoped = true;

    protected $table = 'billing_recurring_runs';

    protected $fillable = ['company_id', 'recurring_id', 'period_on', 'invoice_id', 'outcome', 'note'];

    protected function casts(): array
    {
        return ['period_on' => 'date'];
    }
}
