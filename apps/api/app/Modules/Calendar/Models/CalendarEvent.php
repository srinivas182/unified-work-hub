<?php

declare(strict_types=1);

namespace App\Modules\Calendar\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A meeting, a site visit, or busy time brought in from someone's own calendar.
 *
 * @property string $id
 * @property string $group_id
 * @property string|null $company_id
 * @property string $kind
 * @property string $title
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property bool $all_day
 * @property string|null $location
 * @property string|null $notes
 * @property string|null $job_id
 * @property string|null $job_company_id
 * @property string $organiser_id
 * @property list<string> $attendees
 * @property list<array{name: string|null, email: string}> $guests
 * @property string $source
 * @property string $status
 * @property Carbon|null $updated_at
 */
final class CalendarEvent extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const KINDS = ['meeting', 'site_visit'];

    /** Approved leave (Sprint 26B): an all-day block, made only by the Leave module. */
    public const AWAY = 'away';

    protected bool $companyScoped = true;

    protected bool $groupWideRows = true;

    protected $table = 'calendar_events';

    protected $fillable = [
        'company_id', 'kind', 'title', 'starts_at', 'ends_at', 'all_day', 'location', 'notes', 'job_id', 'job_company_id',
        'organiser_id', 'attendees', 'guests', 'source', 'status',
    ];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'all_day' => 'boolean', 'guests' => 'array'];
    }

    /**
     * Postgres uuid[] <-> list of ids.
     *
     * @return Attribute<list<string>, list<string>>
     */
    protected function attendees(): Attribute
    {
        return Attribute::make(
            get: function (mixed $value, array $attributes): array {
                $inner = trim((string) ($attributes['attendee_ids'] ?? '{}'), '{}');

                return $inner === '' ? [] : array_values(array_map(static fn (string $v): string => trim($v, '"'), explode(',', $inner)));
            },
            set: fn (array $ids): array => ['attendee_ids' => '{'.implode(',', array_values(array_unique($ids))).'}'],
        );
    }

    /**
     * Everyone from the workspace who takes part: the organiser and attendees.
     *
     * @return list<string>
     */
    public function people(): array
    {
        return array_values(array_unique([$this->organiser_id, ...$this->attendees]));
    }

    public function involves(string $userId): bool
    {
        return in_array($userId, $this->people(), true);
    }
}
