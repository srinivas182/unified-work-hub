<?php

declare(strict_types=1);

namespace App\Modules\Time\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A job's budget: money and/or hours, with the percentage that warns.
 *
 * @property string $id
 * @property string $company_id
 * @property string $job_id
 * @property int|null $budget_minor
 * @property int|null $budget_minutes
 * @property int $alert_percent
 * @property int $alerted_percent
 * @property string $updated_by
 */
final class JobBudget extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected $table = 'time_job_budgets';

    protected $fillable = ['company_id', 'job_id', 'budget_minor', 'budget_minutes', 'alert_percent', 'alerted_percent', 'updated_by'];

    protected function casts(): array
    {
        return ['budget_minor' => 'integer', 'budget_minutes' => 'integer', 'alert_percent' => 'integer', 'alerted_percent' => 'integer'];
    }
}
