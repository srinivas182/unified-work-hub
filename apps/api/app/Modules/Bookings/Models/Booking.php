<?php

declare(strict_types=1);

namespace App\Modules\Bookings\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A booking (Sprint 43A).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $service_id
 * @property string $service_name
 * @property string $staff_id
 * @property Carbon $starts_at
 * @property int $minutes
 * @property string|null $client_id
 * @property string $name
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $address
 * @property string|null $note
 * @property string $status
 * @property string|null $cancelled_by
 * @property string $token_hash
 * @property string|null $job_id
 * @property string|null $calendar_event_id
 * @property string $via
 * @property Carbon|null $reminded_at
 * @property Carbon $created_at
 */
final class Booking extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $fillable = ['company_id', 'service_id', 'service_name', 'staff_id', 'starts_at', 'minutes', 'client_id', 'name', 'email', 'phone', 'address', 'note',
        'status', 'cancelled_by', 'token_hash', 'job_id', 'calendar_event_id', 'via', 'reminded_at'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'reminded_at' => 'datetime', 'minutes' => 'integer'];
    }

    public function endsAt(): Carbon
    {
        return $this->starts_at->copy()->addMinutes($this->minutes);
    }
}
