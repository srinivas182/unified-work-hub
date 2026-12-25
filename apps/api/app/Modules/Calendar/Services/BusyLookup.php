<?php

declare(strict_types=1);

namespace App\Modules\Calendar\Services;

use App\Modules\Calendar\Contracts\BusyTimes;
use App\Modules\Calendar\Models\CalendarEvent;

/** Busy intervals from the calendar (Sprint 43A). Titles, places and guests stay private. */
final class BusyLookup implements BusyTimes
{
    public function busy(array $userIds, \DateTimeInterface $from, \DateTimeInterface $to, array $exceptEventIds = []): array
    {
        if ($userIds === []) {
            return [];
        }
        $out = array_fill_keys($userIds, []);
        $events = CalendarEvent::query()->where('status', 'confirmed')->where('starts_at', '<', $to)->where('ends_at', '>', $from)
            ->when($exceptEventIds !== [], fn ($q) => $q->whereNotIn('id', $exceptEventIds))
            ->where(fn ($q) => $q->whereIn('organiser_id', $userIds)->orWhereRaw('attendee_ids && ?::uuid[]', ['{'.implode(',', $userIds).'}']))
            ->get(['organiser_id', 'attendee_ids', 'starts_at', 'ends_at']);
        foreach ($events as $e) {
            $who = array_unique([(string) $e->organiser_id, ...array_map('strval', self::ids($e->getAttribute('attendee_ids')))]);
            foreach ($who as $u) {
                if (array_key_exists($u, $out) && $e->starts_at !== null && $e->ends_at !== null) {
                    $out[$u][] = [$e->starts_at, $e->ends_at];
                }
            }
        }

        return $out;
    }

    /** @return list<string> */
    private static function ids(mixed $raw): array
    {
        if (is_array($raw)) {
            return array_values(array_map('strval', $raw));
        }
        if (is_string($raw) && $raw !== '{}' && $raw !== '') {
            return array_values(array_filter(explode(',', trim($raw, '{}'))));
        }

        return [];
    }
}
