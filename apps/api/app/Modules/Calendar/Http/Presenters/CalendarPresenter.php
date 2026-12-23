<?php

declare(strict_types=1);

namespace App\Modules\Calendar\Http\Presenters;

use App\Modules\Calendar\Models\CalendarConnection;
use App\Modules\Calendar\Models\CalendarEvent;
use App\Modules\Calendar\Permissions;
use App\Modules\Calendar\Services\CalendarAccess;
use App\Modules\Identity\Contracts\People;
use App\Modules\Work\Contracts\JobRef;

final readonly class CalendarPresenter
{
    public function __construct(private People $people, private CalendarAccess $access) {}

    /**
     * @param  iterable<CalendarEvent>  $events
     * @param  list<JobRef>  $deadlines
     * @return array{events: list<array<string, mixed>>, deadlines: list<array<string, mixed>>}
     */
    public function range(iterable $events, array $deadlines): array
    {
        $list = [];
        $ids = [];
        foreach ($events as $e) {
            $list[] = $e;
            foreach ($e->people() as $id) {
                $ids[$id] = true;
            }
        }
        $names = $this->people->names(array_keys($ids));
        $seen = [];

        return [
            'events' => array_map(fn (CalendarEvent $e): array => $this->event($e, $names), $list),
            'deadlines' => array_values(array_filter(array_map(function (JobRef $j) use (&$seen): ?array {
                if (isset($seen[$j->id])) {
                    return null;
                }
                $seen[$j->id] = true;

                return [...$j->toArray(), 'due_at' => $j->dueAt, 'owner_id' => $j->ownerId];
            }, $deadlines))),
        ];
    }

    /**
     * @param  array<string, string>  $names
     * @return array<string, mixed>
     */
    public function event(CalendarEvent $e, array $names = []): array
    {
        $me = $this->access->me();
        $names = $names ?: $this->people->names($e->people());
        // Someone else's own appointments: only that they are busy.
        if ($e->kind === 'external' && $e->organiser_id !== $me) {
            return [
                'id' => $e->id, 'kind' => 'busy', 'title' => 'Busy', 'starts_at' => $e->starts_at->toIso8601String(), 'ends_at' => $e->ends_at->toIso8601String(),
                'all_day' => $e->all_day, 'organiser' => ['id' => $e->organiser_id, 'name' => $names[$e->organiser_id] ?? null], 'attendees' => [],
                'location' => null, 'notes' => null, 'guests' => [], 'job_id' => null, 'company_id' => null, 'can' => ['change' => false, 'notes' => false],
            ];
        }
        $canChange = ! in_array($e->kind, ['external', CalendarEvent::AWAY], true) && ($e->organiser_id === $me || $this->access->can(Permissions::SCHEDULE, $e->company_id));

        return [
            'id' => $e->id,
            'kind' => $e->kind,
            'title' => $e->title,
            'starts_at' => $e->starts_at->toIso8601String(),
            'ends_at' => $e->ends_at->toIso8601String(),
            'all_day' => $e->all_day,
            'location' => $e->location,
            'notes' => $e->notes,
            'company_id' => $e->company_id,
            'job_id' => $e->job_id,
            'organiser' => ['id' => $e->organiser_id, 'name' => $names[$e->organiser_id] ?? null],
            'attendees' => array_map(fn (string $id): array => ['id' => $id, 'name' => $names[$id] ?? null], $e->attendees),
            'guests' => $e->guests,
            'source' => $e->source,
            'status' => $e->status,
            'can' => ['change' => $canChange, 'notes' => $e->kind !== 'external' && ($canChange || $e->involves($me))],
        ];
    }

    /**
     * @param  array<string, bool>  $providers
     * @return array<string, mixed>
     */
    public function connection(?CalendarConnection $c, array $providers): array
    {
        return [
            'connection' => $c === null ? null : [
                'provider' => $c->provider, 'address' => $c->address, 'status' => $c->status, 'problem' => $c->last_error,
                'sync_deadlines' => $c->sync_deadlines, 'last_synced_at' => $c->last_synced_at?->toIso8601String(),
            ],
            'providers' => $providers,
        ];
    }
}
