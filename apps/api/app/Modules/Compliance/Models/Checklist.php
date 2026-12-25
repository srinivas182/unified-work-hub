<?php

declare(strict_types=1);

namespace App\Modules\Compliance\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A check that repeats (Sprint 44A).
 *
 * @property string $id
 * @property string $company_id
 * @property string $name
 * @property string|null $place
 * @property list<array{key: string, label: string, type: string, min?: float|null, max?: float|null, unit?: string|null, photo?: bool}> $items
 * @property string $every
 * @property string|null $assignee_id
 * @property string|null $owner_id
 * @property Carbon $next_due_on
 * @property bool $active
 * @property string|null $created_by
 */
final class Checklist extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'compliance_checklists';

    /** @var array<string, mixed> */
    protected $attributes = ['every' => 'month', 'active' => true];

    protected $fillable = ['company_id', 'name', 'place', 'items', 'every', 'assignee_id', 'owner_id', 'next_due_on', 'active', 'created_by'];

    protected function casts(): array
    {
        return ['items' => 'array', 'next_due_on' => 'date', 'active' => 'boolean'];
    }

    /** The due date after this one. */
    public function after(Carbon $due): Carbon
    {
        return match ($this->every) {
            'day' => $due->copy()->addDay(),
            'week' => $due->copy()->addWeek(),
            'quarter' => $due->copy()->addMonthsNoOverflow(3),
            'year' => $due->copy()->addYearNoOverflow(),
            default => $due->copy()->addMonthNoOverflow(),
        };
    }
}
