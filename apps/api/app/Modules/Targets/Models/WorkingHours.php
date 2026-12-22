<?php

declare(strict_types=1);

namespace App\Modules\Targets\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $group_id
 * @property string|null $company_id
 * @property string $timezone
 * @property array<int, list<array{0: string, 1: string}>> $week
 * @property bool $public_holidays
 * @property list<string> $closed_days
 */
final class WorkingHours extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected bool $groupWideRows = true;

    protected $table = 'target_hours';

    protected $fillable = ['company_id', 'timezone', 'week', 'public_holidays', 'closed_days'];

    /**
     * Monday to Friday, 08:00 to 17:00, closed on public holidays.
     *
     * @return array{timezone: string, week: array<int, list<array{0: string, 1: string}>>, public_holidays: bool, closed_days: list<string>}
     */
    public static function defaults(): array
    {
        $day = [['08:00', '17:00']];

        return ['timezone' => (string) config('uwh.targets.timezone'), 'week' => [1 => $day, 2 => $day, 3 => $day, 4 => $day, 5 => $day, 6 => [], 7 => []], 'public_holidays' => true, 'closed_days' => []];
    }

    protected function casts(): array
    {
        return ['week' => 'array', 'public_holidays' => 'boolean', 'closed_days' => 'array'];
    }
}
