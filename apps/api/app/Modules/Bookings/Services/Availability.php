<?php

declare(strict_types=1);

namespace App\Modules\Bookings\Services;

use App\Modules\Bookings\Models\Booking;
use App\Modules\Bookings\Models\Page;
use App\Modules\Bookings\Models\Service;
use App\Modules\Calendar\Contracts\BusyTimes;
use App\Modules\Identity\Contracts\People;
use App\Modules\Leave\Contracts\AwayDays;
use Illuminate\Support\Carbon;

/**
 * Open times for a service on a day (Sprint 43A, ADR-0121): inside the
 * page's hours, after the notice period, within how far ahead it takes
 * bookings, when someone who does the service is free for its length plus
 * the gap after it. Busy means a booking, anything on their calendar
 * (including visits and their own Outlook or Google calendar) or leave.
 */
final readonly class Availability
{
    public const TZ = 'Africa/Johannesburg';

    public function __construct(private People $people, private BusyTimes $busy, private AwayDays $away) {}

    /**
     * Who does a service: the people named on it, else anyone who can be given work.
     *
     * @return list<array{id: string, name: string}>
     */
    public function staff(Service $s): array
    {
        $all = $this->people->assignable($s->company_id);

        return $s->staff_ids === [] ? $all : array_values(array_filter($all, fn (array $p): bool => in_array($p['id'], $s->staff_ids, true)));
    }

    /**
     * Open start times on a day, each with who is free then (least booked first).
     *
     * @return list<array{time: string, at: string, staff: list<string>}>
     */
    public function slots(Page $page, Service $s, string $date, ?string $staffId = null, ?Booking $moving = null, bool $ignoreNotice = false): array
    {
        $day = Carbon::parse($date, self::TZ)->startOfDay();
        $now = Carbon::now();
        if ($day->lt($now->copy()->setTimezone(self::TZ)->startOfDay()) || $day->gt($now->copy()->setTimezone(self::TZ)->startOfDay()->addDays($page->days_ahead))) {
            return [];
        }
        $hours = $page->hours[(string) $day->isoWeekday()] ?? [];
        if ($hours === []) {
            return [];
        }
        $staff = array_column($this->staff($s), 'id');
        if ($staffId !== null) {
            $staff = in_array($staffId, $staff, true) ? [$staffId] : [];
        }
        $staff = array_values(array_diff($staff, $this->away->awayOn($staff, $day->toDateString())));
        if ($staff === []) {
            return [];
        }
        $from = $day->copy()->utc();
        $to = $day->copy()->endOfDay()->utc();
        $busy = $this->busy->busy($staff, $from, $to, $moving?->calendar_event_id !== null ? [$moving->calendar_event_id] : []);
        foreach (Booking::query()->whereIn('staff_id', $staff)->where('status', 'booked')->when($moving !== null, fn ($q) => $q->whereKeyNot($moving?->id))->where('starts_at', '<', $to)->where('starts_at', '>', $from->copy()->subHours(12))->get() as $b) {
            $busy[$b->staff_id][] = [$b->starts_at, $b->endsAt()]; // also when the calendar entry is missing
        }
        $load = array_fill_keys($staff, 0);
        foreach ($busy as $u => $list) {
            foreach ($list as [$a, $b]) {
                $load[$u] = ($load[$u] ?? 0) + (int) (Carbon::instance($b)->diffInMinutes(Carbon::instance($a), true));
            }
        }
        $earliest = $ignoreNotice ? $now->copy() : $now->copy()->addHours($page->notice_hours);
        $step = $s->minutes <= 30 ? 15 : 30;
        $out = [];
        foreach ($hours as [$open, $close]) {
            $t = Carbon::parse($day->toDateString().' '.$open, self::TZ);
            $end = Carbon::parse($day->toDateString().' '.$close, self::TZ);
            for (; $t->copy()->addMinutes($s->minutes)->lte($end); $t->addMinutes($step)) {
                if ($t->lt($earliest)) {
                    continue;
                }
                $slotEnd = $t->copy()->addMinutes($s->minutes + $s->buffer_minutes);
                $free = array_values(array_filter($staff, function (string $u) use ($busy, $t, $slotEnd, $s): bool {
                    foreach ($busy[$u] ?? [] as [$a, $b]) {
                        if (Carbon::instance($a)->lt($slotEnd) && Carbon::instance($b)->copy()->addMinutes($s->buffer_minutes)->gt($t)) {
                            return false;
                        }
                    }

                    return true;
                }));
                if ($free !== []) {
                    usort($free, fn (string $x, string $y): int => ($load[$x] ?? 0) <=> ($load[$y] ?? 0));
                    $out[] = ['time' => $t->format('H:i'), 'at' => $t->copy()->utc()->toIso8601String(), 'staff' => $free];
                }
            }
        }

        return $out;
    }

    /**
     * Which of the next days have any open time, for the date picker.
     *
     * @return list<string>
     */
    public function openDays(Page $page, Service $s, ?string $staffId = null, int $days = 21): array
    {
        $start = Carbon::now(self::TZ)->startOfDay();
        $out = [];
        for ($i = 0; $i < min($days, $page->days_ahead + 1); $i++) {
            $d = $start->copy()->addDays($i)->toDateString();
            if ($this->slots($page, $s, $d, $staffId) !== []) {
                $out[] = $d;
            }
        }

        return $out;
    }
}
