<?php

declare(strict_types=1);

namespace App\Modules\Contracts\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A contract with a client or supplier (Sprint 43B).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $title
 * @property string $party_kind
 * @property string|null $client_id
 * @property string $party_name
 * @property string|null $reference
 * @property Carbon $starts_on
 * @property Carbon|null $ends_on
 * @property int $notice_days
 * @property int $alert_days
 * @property string $renewal
 * @property int $renew_months
 * @property int|null $value_minor
 * @property string $value_period
 * @property string|null $owner_id
 * @property string $status
 * @property string|null $notes
 * @property string|null $file_path
 * @property string|null $file_name
 * @property string|null $job_id
 * @property list<string> $alerts_done
 * @property string|null $created_by
 */
final class Contract extends Model
{
    use BelongsToTenant;
    use HasUuids;

    /** @var array<string, mixed> */
    protected $attributes = ['alert_days' => 30, 'notice_days' => 30, 'renew_months' => 12];

    protected $fillable = ['company_id', 'title', 'party_kind', 'client_id', 'party_name', 'reference', 'starts_on', 'ends_on', 'notice_days', 'alert_days', 'renewal', 'renew_months',
        'value_minor', 'value_period', 'owner_id', 'status', 'notes', 'file_path', 'file_name', 'job_id', 'alerts_done', 'created_by'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'alerts_done' => 'array', 'notice_days' => 'integer', 'alert_days' => 'integer', 'renew_months' => 'integer', 'value_minor' => 'integer'];
    }

    /** The last day to give notice (or to decide), or null when there's no end date. */
    public function decideBy(): ?Carbon
    {
        return $this->ends_on?->copy()->subDays($this->notice_days);
    }

    /** What it's worth over a year (for the overview); null when there's no value or it's a once-off. */
    public function yearlyMinor(): ?int
    {
        return match (true) {
            $this->value_minor === null => null,
            $this->value_period === 'month' => $this->value_minor * 12,
            $this->value_period === 'year' => $this->value_minor,
            default => null,
        };
    }
}
