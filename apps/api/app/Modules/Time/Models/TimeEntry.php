<?php

declare(strict_types=1);

namespace App\Modules\Time\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Time someone worked: a running or stopped timer, a grid cell, or a phone entry.
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $user_id
 * @property string|null $job_id
 * @property string|null $client_id
 * @property Carbon $worked_on
 * @property int $minutes
 * @property Carbon|null $started_at
 * @property Carbon|null $ended_at
 * @property bool $billable
 * @property string|null $note
 * @property string $source
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class TimeEntry extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected $table = 'time_entries';

    protected $fillable = ['company_id', 'user_id', 'job_id', 'client_id', 'worked_on', 'minutes', 'started_at', 'ended_at', 'billable', 'note', 'source'];

    protected function casts(): array
    {
        return ['worked_on' => 'date', 'minutes' => 'integer', 'started_at' => 'datetime', 'ended_at' => 'datetime', 'billable' => 'boolean'];
    }

    public function running(): bool
    {
        return $this->started_at !== null && $this->ended_at === null;
    }
}
