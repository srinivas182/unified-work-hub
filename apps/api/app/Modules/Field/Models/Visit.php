<?php

declare(strict_types=1);

namespace App\Modules\Field\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A visit to a site for a job (Sprint 42A).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $job_id
 * @property string|null $technician_id
 * @property Carbon|null $starts_at
 * @property int $minutes
 * @property string|null $address
 * @property string|null $area
 * @property string|null $contact_name
 * @property string|null $contact_phone
 * @property string|null $notes
 * @property string $status
 * @property Carbon|null $on_way_at
 * @property Carbon|null $arrived_at
 * @property Carbon|null $finished_at
 * @property string|null $outcome
 * @property string|null $calendar_event_id
 * @property string|null $created_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class Visit extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const OPEN = ['planned', 'on_the_way', 'on_site'];

    protected $table = 'field_visits';

    protected $fillable = ['company_id', 'job_id', 'technician_id', 'starts_at', 'minutes', 'address', 'area', 'contact_name', 'contact_phone', 'notes', 'status',
        'on_way_at', 'arrived_at', 'finished_at', 'outcome', 'calendar_event_id', 'created_by'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'on_way_at' => 'datetime', 'arrived_at' => 'datetime', 'finished_at' => 'datetime', 'minutes' => 'integer'];
    }

    public function endsAt(): ?Carbon
    {
        return $this->starts_at?->copy()->addMinutes($this->minutes);
    }
}
