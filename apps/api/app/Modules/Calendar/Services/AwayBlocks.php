<?php

declare(strict_types=1);

namespace App\Modules\Calendar\Services;

use App\Modules\Calendar\Contracts\AwayTime;
use App\Modules\Calendar\Jobs\PushToCalendars;
use App\Modules\Calendar\Models\CalendarEvent;
use Illuminate\Support\Carbon;

final readonly class AwayBlocks implements AwayTime
{
    public function markAway(?string $companyId, string $userId, string $title, string $fromDate, string $toDate): string
    {
        $event = CalendarEvent::query()->create([
            'company_id' => $companyId, 'kind' => CalendarEvent::AWAY, 'title' => mb_substr($title, 0, 200),
            'starts_at' => Carbon::parse($fromDate)->startOfDay(), 'ends_at' => Carbon::parse($toDate)->addDay()->startOfDay(), 'all_day' => true,
            'organiser_id' => $userId, 'attendees' => [], 'guests' => [], 'source' => 'hub', 'status' => 'confirmed',
        ]);
        PushToCalendars::dispatch($event->group_id, $event->id, [$userId])->afterCommit();

        return $event->id;
    }

    public function clearAway(string $eventId): void
    {
        $event = CalendarEvent::query()->find($eventId);
        if (! $event instanceof CalendarEvent || $event->kind !== CalendarEvent::AWAY || $event->status === 'cancelled') {
            return;
        }
        $event->forceFill(['status' => 'cancelled'])->save();
        PushToCalendars::dispatch($event->group_id, $event->id, [$event->organiser_id])->afterCommit();
    }
}
