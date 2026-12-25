<?php

declare(strict_types=1);

namespace App\Modules\Calendar\Services;

use App\Modules\Calendar\Contracts\VisitTime;
use App\Modules\Calendar\Jobs\PushToCalendars;
use App\Modules\Calendar\Models\CalendarEvent;

/** Field visits as site visits on the technician's calendar (Sprint 42A). */
final readonly class VisitBlocks implements VisitTime
{
    public function book(?string $eventId, string $companyId, string $userId, string $title, \DateTimeInterface $startsAt, \DateTimeInterface $endsAt, ?string $location, string $jobId, string $kind = 'site_visit'): string
    {
        $values = ['company_id' => $companyId, 'kind' => in_array($kind, CalendarEvent::KINDS, true) ? $kind : 'site_visit', 'title' => mb_substr($title, 0, 200), 'starts_at' => $startsAt, 'ends_at' => $endsAt, 'all_day' => false,
            'location' => $location !== null ? mb_substr($location, 0, 200) : null, 'job_id' => $jobId, 'job_company_id' => $companyId,
            'organiser_id' => $userId, 'attendees' => [], 'guests' => [], 'source' => 'hub', 'status' => 'confirmed'];
        $event = $eventId !== null ? CalendarEvent::query()->find($eventId) : null;
        $before = $event?->organiser_id;
        if ($event instanceof CalendarEvent) {
            $event->forceFill($values)->save();
        } else {
            $event = CalendarEvent::query()->create($values);
        }
        $tell = array_values(array_unique(array_filter([$userId, $before], 'is_string')));
        PushToCalendars::dispatch($event->group_id, $event->id, $tell)->afterCommit();

        return $event->id;
    }

    public function cancel(string $eventId): void
    {
        $event = CalendarEvent::query()->find($eventId);
        if (! $event instanceof CalendarEvent || $event->status === 'cancelled') {
            return;
        }
        $event->forceFill(['status' => 'cancelled'])->save();
        PushToCalendars::dispatch($event->group_id, $event->id, [$event->organiser_id])->afterCommit();
    }
}
