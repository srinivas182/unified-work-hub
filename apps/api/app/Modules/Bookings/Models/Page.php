<?php

declare(strict_types=1);

namespace App\Modules\Bookings\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A company's booking page (Sprint 43A).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property bool $enabled
 * @property array<int|string, list<array{0: string, 1: string}>> $hours
 * @property int $notice_hours
 * @property int $days_ahead
 * @property bool $choose_staff
 * @property bool $phone_required
 * @property string|null $intro
 */
final class Page extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'booking_pages';

    protected $fillable = ['company_id', 'enabled', 'hours', 'notice_hours', 'days_ahead', 'choose_staff', 'phone_required', 'intro'];

    protected function casts(): array
    {
        return ['hours' => 'array', 'enabled' => 'boolean', 'choose_staff' => 'boolean', 'phone_required' => 'boolean', 'notice_hours' => 'integer', 'days_ahead' => 'integer'];
    }
}
