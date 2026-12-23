<?php

declare(strict_types=1);

namespace App\Modules\Delivery\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A collection or delivery on a job (Sprint 28B).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $job_id
 * @property string $kind
 * @property string $address
 * @property string|null $place
 * @property string|null $contact_name
 * @property string|null $contact_phone
 * @property Carbon|null $window_from
 * @property Carbon|null $window_to
 * @property Carbon $run_date
 * @property string|null $driver_id
 * @property int $sequence
 * @property string $status
 * @property string|null $code
 * @property list<string> $photos
 * @property string|null $signature
 * @property string|null $signed_by
 * @property bool|null $code_ok
 * @property string|null $note
 * @property string|null $failed_reason
 * @property string|null $lat
 * @property string|null $lng
 * @property Carbon|null $arrived_at
 * @property Carbon|null $done_at
 * @property string|null $done_by
 * @property string|null $client_ref
 * @property string|null $track_token_hash
 * @property Carbon|null $tracking_sent_at
 * @property string $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class Stop extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected $table = 'delivery_stops';

    protected $fillable = ['company_id', 'job_id', 'kind', 'address', 'place', 'contact_name', 'contact_phone', 'window_from', 'window_to', 'run_date', 'driver_id', 'sequence', 'status',
        'code', 'photos', 'signature', 'signed_by', 'code_ok', 'note', 'failed_reason', 'lat', 'lng', 'arrived_at', 'done_at', 'done_by', 'client_ref', 'created_by', 'track_token_hash', 'tracking_sent_at'];

    protected function casts(): array
    {
        return ['window_from' => 'datetime', 'window_to' => 'datetime', 'run_date' => 'date', 'sequence' => 'integer', 'photos' => 'array', 'code_ok' => 'boolean',
            'arrived_at' => 'datetime', 'done_at' => 'datetime', 'tracking_sent_at' => 'datetime'];
    }
}
