<?php

declare(strict_types=1);

namespace App\Modules\Calendar\Services;

use App\Modules\Calendar\Data\EventInput;
use App\Modules\Calendar\Events\VisitScheduled;
use App\Modules\Calendar\Jobs\PushToCalendars;
use App\Modules\Calendar\Models\CalendarEvent;
use App\Modules\Calendar\Notifications\YouWereBooked;
use App\Modules\Calendar\Permissions;
use App\Modules\Identity\Contracts\People;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Work\Contracts\JobRef;
use App\Modules\Work\Contracts\Jobs;
use App\Support\Http\ProblemException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Booking meetings and site visits, optionally on a job (ADR-0025). People
 * booked are told, the job's history shows it, and everyone's connected
 * Outlook or Google calendar gets the entry.
 */
final readonly class Schedule
{
    private const MAX_RANGE_DAYS = 62;

    public function __construct(
        private CalendarAccess $access,
        private People $people,
        private Jobs $jobs,
        private Organisations $organisations,
        private CalendarLinks $links,
    ) {}

    /**
     * Entries and job deadlines between two times.
     *
     * @param  list<string>  $people  Whose calendars (empty: your own)
     * @return array{events: Collection<int, CalendarEvent>, deadlines: list<JobRef>}
     */
    public function between(CarbonImmutable $from, CarbonImmutable $to, array $people, ?string $jobId = null): array
    {
        if ($to->lte($from) || $from->diffInDays($to) > self::MAX_RANGE_DAYS) {
            throw new ProblemException(422, 'bad-range', 'Choose a shorter period', 'Show up to two months at a time.');
        }
        $me = $this->access->me();
        $people = $people === [] ? [$me] : array_values(array_unique($people));
        $query = $this->access->visible(CalendarEvent::query())->where('status', 'confirmed')
            ->where('starts_at', '<', $to)->where('ends_at', '>', $from);
        if ($jobId !== null) {
            $query->where('job_id', $jobId);
        } else {
            $query->where(function ($q) use ($people): void {
                $q->whereIn('organiser_id', $people);
                foreach ($people as $id) {
                    $q->orWhereRaw('?::uuid = ANY (attendee_ids)', [$id]);
                }
            });
        }
        $deadlines = [];
        if ($jobId === null) {
            foreach ($people as $id) {
                if ($id === $me || $this->access->isStaff()) {
                    array_push($deadlines, ...$this->jobs->deadlines($from, $to, $id));
                }
            }
        }

        return ['events' => $query->orderBy('starts_at')->limit(1000)->get(), 'deadlines' => $deadlines];
    }

    public function book(EventInput $in): CalendarEvent
    {
        if (! $this->access->isStaff()) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'Calendars are for your team.');
        }
        $me = $this->access->me();
        $job = $in->jobId !== null ? ($this->jobs->find($in->jobId)
            ?? throw new ProblemException(422, 'unknown-job', 'Job not found', 'That job doesn’t exist or you can’t see it.')) : null;
        $companyId = $job->companyId ?? $in->companyId;
        if ($companyId !== null && ! in_array($companyId, $this->organisations->companyIds(), true)) {
            throw new ProblemException(422, 'unknown-company', 'Unknown company', 'That company isn’t in this workspace.');
        }
        $attendees = array_values(array_unique(array_diff($in->attendees ?? [], [$me])));
        $this->assertCanInvite($attendees, $companyId);
        [$start, $end] = $this->times($in->startsAt, $in->endsAt, (bool) $in->allDay);

        $event = DB::transaction(fn (): CalendarEvent => CalendarEvent::create([
            'company_id' => $companyId,
            'kind' => in_array($in->kind, CalendarEvent::KINDS, true) ? $in->kind : 'meeting',
            'title' => $in->title ?? ($job !== null ? "{$job->reference}: {$job->title}" : 'Meeting'),
            'starts_at' => $start,
            'ends_at' => $end,
            'all_day' => (bool) $in->allDay,
            'location' => $in->location,
            'job_id' => $job?->id,
            'job_company_id' => $job?->companyId,
            'organiser_id' => $me,
            'attendees' => $attendees,
            'guests' => $in->guests ?? [],
            'source' => 'hub',
            'status' => 'confirmed',
        ]));
        $this->afterChange($event, 'booked', $attendees);

        return $event;
    }

    public function change(CalendarEvent $event, EventInput $in): CalendarEvent
    {
        $this->assertNotLeave($event);
        $this->access->assertChange($event);
        $before = $event->people();
        $moved = false;
        if ($in->startsAt !== null || $in->endsAt !== null || $in->allDay !== null) {
            [$start, $end] = $this->times($in->startsAt ?? $event->starts_at->toImmutable(), $in->endsAt ?? $event->ends_at->toImmutable(), $in->allDay ?? $event->all_day);
            $moved = ! $start->eq($event->starts_at) || ! $end->eq($event->ends_at);
            $event->fill(['starts_at' => $start, 'ends_at' => $end, 'all_day' => $in->allDay ?? $event->all_day]);
        }
        if ($in->attendees !== null) {
            $attendees = array_values(array_unique(array_diff($in->attendees, [$event->organiser_id])));
            $this->assertCanInvite(array_values(array_diff($attendees, $event->attendees)), $event->company_id);
            $event->attendees = $attendees;
        }
        $event->fill(array_filter(['title' => $in->title, 'location' => $in->location, 'guests' => $in->guests, 'kind' => in_array($in->kind, CalendarEvent::KINDS, true) ? $in->kind : null], fn ($v) => $v !== null));
        $event->save();
        $added = array_values(array_diff($event->people(), $before, [$this->access->me()]));
        $this->afterChange($event, $moved ? 'moved' : 'changed', $added, array_values(array_diff($before, $event->people())));

        return $event;
    }

    public function cancel(CalendarEvent $event): void
    {
        $this->assertNotLeave($event);
        $this->access->assertChange($event);
        $event->forceFill(['status' => 'cancelled'])->save();
        $this->afterChange($event, 'cancelled', []);
    }

    /** Meeting notes: anyone taking part (or who may change it). */
    public function notes(CalendarEvent $event, ?string $notes): CalendarEvent
    {
        if (! $event->involves($this->access->me())) {
            $this->access->assertChange($event);
        }
        $event->forceFill(['notes' => $notes])->save();

        return $event;
    }

    /** Leave on the calendar is changed or cancelled on the Leave page (Sprint 26B). */
    private function assertNotLeave(CalendarEvent $event): void
    {
        if ($event->kind === CalendarEvent::AWAY) {
            throw new ProblemException(409, 'leave', 'This is leave', 'Change or cancel leave on the Leave page.');
        }
    }

    /**
     * @param  list<string>  $tell  people to tell
     * @param  list<string>  $removed  people who were taken off (their calendars lose it)
     */
    private function afterChange(CalendarEvent $event, string $change, array $tell, array $removed = []): void
    {
        if ($event->job_id !== null && $change !== 'changed') {
            $this->jobs->note($event->job_id, $event->kind === 'site_visit' ? 'visit_'.$change : 'meeting_'.$change, [
                'title' => $event->title,
                'starts_at' => $event->starts_at->toIso8601String(),
                'event_id' => $event->id,
            ], internal: false);
        }
        VisitScheduled::dispatch($event->group_id, $event->id, $event->job_id, $event->kind, $change, $event->starts_at->toIso8601String());
        PushToCalendars::dispatch($event->group_id, $event->id, [...$event->people(), ...$removed])->afterCommit();

        $tell = array_values(array_diff($tell, [$this->access->me()]));
        if ($tell !== [] && $event->status === 'confirmed') {
            $names = $this->people->names([$this->access->me()]);
            $this->people->notify($tell, (new YouWereBooked(
                $event->kind,
                $event->title,
                $event->starts_at->toImmutable(),
                $event->location,
                $names[$this->access->me()] ?? 'Someone',
                $this->links->event($event),
            ))->withBrand($this->organisations->mailBrand($event->company_id)));
        }
    }

    /** @param list<string> $attendees */
    private function assertCanInvite(array $attendees, ?string $companyId): void
    {
        if ($attendees === []) {
            return;
        }
        if (! $this->access->can(Permissions::SCHEDULE, $companyId)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can book only your own time. Ask a supervisor to book others.');
        }
        foreach ($attendees as $id) {
            if (! $this->people->isColleague($id)) {
                throw new ProblemException(422, 'not-a-colleague', 'Can’t invite them', 'You can book people on your team.');
            }
        }
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function times(?CarbonImmutable $start, ?CarbonImmutable $end, bool $allDay): array
    {
        if ($start === null) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Choose when it starts.', ['errors' => ['starts_at' => ['Choose when it starts.']]]);
        }
        $start = $start->utc();
        $end = ($end ?? $start->addHour())->utc();
        if ($allDay) {
            $start = $start->startOfDay();
            $end = $end->startOfDay()->max($start->addDay());
        }
        if ($end->lte($start) || $start->diffInDays($end) > 31) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'It must end after it starts, within a month.', ['errors' => ['ends_at' => ['It must end after it starts.']]]);
        }

        return [$start, $end];
    }
}
