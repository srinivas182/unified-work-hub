<?php

declare(strict_types=1);

namespace App\Modules\Bookings\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Something a client can book (Sprint 43A).
 *
 * @property string $id
 * @property string $company_id
 * @property string $name
 * @property string|null $description
 * @property int $minutes
 * @property int $buffer_minutes
 * @property int|null $price_minor
 * @property string $place
 * @property list<string> $staff_ids
 * @property bool $active
 * @property int $position
 */
final class Service extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'booking_services';

    protected $fillable = ['company_id', 'name', 'description', 'minutes', 'buffer_minutes', 'price_minor', 'place', 'staff_ids', 'active', 'position'];

    protected function casts(): array
    {
        return ['staff_ids' => 'array', 'active' => 'boolean', 'minutes' => 'integer', 'buffer_minutes' => 'integer', 'price_minor' => 'integer', 'position' => 'integer'];
    }
}
