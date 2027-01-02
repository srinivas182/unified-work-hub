<?php

declare(strict_types=1);

namespace App\Modules\Calendar\Http\Controllers;

use App\Modules\Calendar\Http\Presenters\CalendarPresenter;
use App\Modules\Calendar\Http\Requests\ChangeEventRequest;
use App\Modules\Calendar\Http\Requests\EventRequest;
use App\Modules\Calendar\Services\CalendarAccess;
use App\Modules\Calendar\Services\Schedule;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The calendar: meetings, site visits, busy times and job deadlines. */
final readonly class CalendarController
{
    public function __construct(private Schedule $schedule, private CalendarAccess $access, private CalendarPresenter $presenter) {}

    /**
     * Entries and job deadlines between `from` and `to` (up to two months),
     * for you or for `people[]` (colleagues you can see), or for one `job_id`.
     *
     * @response array{events: list<array<string, mixed>>, deadlines: list<array<string, mixed>>}
     */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'from' => ['required', 'date'],
            'to' => ['required', 'date'],
            'people' => ['nullable', 'array', 'max:50'],
            'people.*' => ['uuid'],
            'job_id' => ['nullable', 'uuid'],
        ]);
        $result = $this->schedule->between(CarbonImmutable::parse($data['from']), CarbonImmutable::parse($data['to']), array_values($data['people'] ?? []), $data['job_id'] ?? null);

        return response()->json($this->presenter->range($result['events'], $result['deadlines']));
    }

    /** Book a meeting or a site visit (on a job with `job_id`), for you and `attendees`. */
    public function store(EventRequest $request): JsonResponse
    {
        $event = $this->schedule->book($request->toInput());

        return response()->json(['data' => $this->presenter->event($event)], 201);
    }

    /** @response array{data: array<string, mixed>} */
    public function show(string $event): JsonResponse
    {
        return response()->json(['data' => $this->presenter->event($this->access->event($event))]);
    }

    /** Move it, rename it or change who comes. */
    public function update(ChangeEventRequest $request, string $event): JsonResponse
    {
        return response()->json(['data' => $this->presenter->event($this->schedule->change($this->access->event($event), $request->toInput()))]);
    }

    public function destroy(string $event): Response
    {
        $this->schedule->cancel($this->access->event($event));

        return response()->noContent();
    }

    /** Meeting notes, shared with everyone taking part. */
    public function notes(Request $request, string $event): JsonResponse
    {
        $data = $request->validate(['notes' => ['present', 'nullable', 'string', 'max:20000']]);

        return response()->json(['data' => $this->presenter->event($this->schedule->notes($this->access->event($event), $data['notes']))]);
    }
}
