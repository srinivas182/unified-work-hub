<?php

declare(strict_types=1);

namespace App\Modules\Calendar\Services;

use App\Modules\Calendar\CalendarProviders\CalendarProviders;
use App\Modules\Calendar\CalendarProviders\EventPayload;
use App\Modules\Calendar\CalendarProviders\ExternalChange;
use App\Modules\Calendar\Models\CalendarConnection;
use App\Modules\Calendar\Models\CalendarEvent;
use App\Modules\Calendar\Models\CalendarLink;
use App\Modules\Work\Contracts\Jobs;
use App\Support\OAuth\AccessRefused;
use Carbon\CarbonImmutable;

/**
 * Two-way sync with one person's own calendar (runs as that person, so
 * only their connection is visible):
 * - out: entries they take part in, and their own job deadlines;
 * - in: changes the organiser makes to our entries in their own calendar
 *   (time, title, cancelling); anything else becomes "busy" time.
 */
final readonly class CalendarSync
{
    private const MAX_PAGES = 5;

    public function __construct(private CalendarProviders $providers, private Jobs $jobs, private CalendarLinks $links) {}

    public function connection(string $userId): ?CalendarConnection
    {
        return CalendarConnection::query()->where('user_id', $userId)->where('status', 'active')->first();
    }

    /** Puts the entry in (or takes it out of) the person's calendar. */
    public function pushEvent(CalendarConnection $connection, CalendarEvent $event): void
    {
        $link = CalendarLink::query()->where('connection_id', $connection->id)->where('event_id', $event->id)->first();
        $this->guard($connection, function () use ($connection, $event, $link): void {
            $provider = $this->providers->get($connection->provider);
            if ($event->status !== 'confirmed' || ! $event->involves($connection->user_id)) {
                if ($link !== null) {
                    $provider->delete($connection, $link->external_id);
                    $link->delete();
                }

                return;
            }
            $payload = $this->payload($event);
            if ($link !== null && $link->fingerprint === $payload->fingerprint()) {
                return;
            }
            $id = $provider->upsert($connection, $link?->external_id, $payload);
            CalendarLink::query()->updateOrCreate(
                ['connection_id' => $connection->id, 'event_id' => $event->id],
                ['external_id' => $id, 'fingerprint' => $payload->fingerprint()],
            );
        });
    }

    /** One sync run: changes in, then deadlines out. */
    public function sync(CalendarConnection $connection): void
    {
        $this->guard($connection, function () use ($connection): void {
            $provider = $this->providers->get($connection->provider);
            for ($page = 0; $page < self::MAX_PAGES; $page++) {
                $batch = $provider->changes($connection);
                foreach ($batch->changes as $change) {
                    $this->pull($connection, $change);
                }
                $connection->forceFill(['sync_cursor' => $batch->cursor])->save();
                if (! $batch->more) {
                    break;
                }
            }
            if ($connection->sync_deadlines) {
                $this->pushDeadlines($connection);
            }
            $connection->forceFill(['last_synced_at' => now(), 'last_error' => null])->save();
        });
    }

    private function pull(CalendarConnection $connection, ExternalChange $change): void
    {
        $link = CalendarLink::query()->where('connection_id', $connection->id)->where('external_id', $change->externalId)->first();
        if ($link?->job_id !== null) {
            return; // deadlines are ours: the job decides
        }
        $event = $link?->event_id !== null ? CalendarEvent::query()->find($link->event_id) : null;
        if ($event !== null && $event->kind !== 'external') {
            // Our entry: only its organiser's changes count; anyone else's calendar is put back on the next push.
            if ($event->organiser_id !== $connection->user_id || $event->status !== 'confirmed') {
                return;
            }
            if ($change->cancelled) {
                $event->forceFill(['status' => 'cancelled'])->save();

                return;
            }
            if ($change->startsAt !== null && $change->endsAt !== null && $change->endsAt->gt($change->startsAt)) {
                $event->fill(['starts_at' => $change->startsAt, 'ends_at' => $change->endsAt, 'all_day' => $change->allDay]);
            }
            $event->fill(array_filter(['title' => $change->title, 'location' => $change->location], fn ($v) => $v !== null && $v !== ''))->save();
            $link->forceFill(['fingerprint' => $this->payload($event)->fingerprint()])->save();

            return;
        }
        // Their own appointments: kept as busy time (others see only "Busy").
        if ($change->cancelled || $change->startsAt === null || $change->endsAt === null) {
            $event?->delete();
            $link?->delete();

            return;
        }
        $event ??= new CalendarEvent(['kind' => 'external', 'organiser_id' => $connection->user_id, 'source' => $connection->provider, 'status' => 'confirmed', 'attendees' => [], 'guests' => []]);
        $event->fill([
            'title' => $change->title ?? 'Busy',
            'starts_at' => $change->startsAt,
            'ends_at' => $change->endsAt->max($change->startsAt->addMinute()),
            'all_day' => $change->allDay,
            'location' => $change->location,
        ])->save();
        CalendarLink::query()->updateOrCreate(['connection_id' => $connection->id, 'external_id' => $change->externalId], ['event_id' => $event->id]);
    }

    private function pushDeadlines(CalendarConnection $connection): void
    {
        $provider = $this->providers->get($connection->provider);
        $wanted = [];
        $from = CarbonImmutable::now()->startOfDay();
        foreach ($this->jobs->deadlinesOwnedBy($connection->user_id, $from, $from->addDays((int) config('uwh.calendar.deadline_days'))) as $job) {
            $due = CarbonImmutable::parse((string) $job->dueAt);
            $wanted[$job->id] = new EventPayload("Due: {$job->reference} {$job->title}", $due->subMinutes(30), $due, false, null,
                "Deadline for {$job->reference}. Status: {$job->statusName}.");
        }
        $existing = CalendarLink::query()->where('connection_id', $connection->id)->whereNotNull('job_id')->get()->keyBy('job_id');
        foreach ($wanted as $jobId => $payload) {
            $link = $existing->get($jobId);
            if ($link !== null && $link->fingerprint === $payload->fingerprint()) {
                continue;
            }
            $id = $provider->upsert($connection, $link?->external_id, $payload);
            CalendarLink::query()->updateOrCreate(['connection_id' => $connection->id, 'job_id' => $jobId], ['external_id' => $id, 'fingerprint' => $payload->fingerprint()]);
        }
        foreach ($existing as $jobId => $link) {
            if (! isset($wanted[$jobId])) {
                $provider->delete($connection, $link->external_id); // done, moved out of range or given to someone else
                $link->delete();
            }
        }
    }

    private function payload(CalendarEvent $event): EventPayload
    {
        $lines = array_filter([
            $event->kind === 'site_visit' ? 'Site visit booked in Unified Work Hub.' : 'Meeting booked in Unified Work Hub.',
            $this->links->event($event),
        ]);

        return new EventPayload($event->title, $event->starts_at->toImmutable(), $event->ends_at->toImmutable(), $event->all_day, $event->location, implode("\n", $lines));
    }

    private function guard(CalendarConnection $connection, \Closure $work): void
    {
        try {
            $work();
        } catch (AccessRefused) {
            $connection->forceFill(['status' => 'needs_reconnect', 'last_error' => 'Your calendar stopped accepting our access. Connect it again.'])->save();
        }
    }
}
