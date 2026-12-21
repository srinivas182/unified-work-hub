<?php

declare(strict_types=1);

namespace App\Modules\Calendar\Http\Controllers;

use App\Modules\Calendar\Data\EventInput;
use App\Modules\Calendar\Http\Presenters\CalendarPresenter;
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
    public function store(Request $request): JsonResponse
    {
        $event = $this->schedule->book($this->input($request, true));

        return response()->json(['data' => $this->presenter->event($event)], 201);
    }

    /** @response array{data: array<string, mixed>} */
    public function show(string $event): JsonResponse
    {
        return response()->json(['data' => $this->presenter->event($this->access->event($event))]);
    }

    /** Move it, rename it or change who comes. */
    public function update(Request $request, string $event): JsonResponse
    {
        return response()->json(['data' => $this->presenter->event($this->schedule->change($this->access->event($event), $this->input($request, false)))]);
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

    private function input(Request $request, bool $creating): EventInput
    {
        $req = $creating ? 'required' : 'sometimes';
        $data = $request->validate([
            'kind' => [$creating ? 'nullable' : 'sometimes', 'in:meeting,site_visit'],
            'title' => ['sometimes', 'nullable', 'string', 'max:200'],
            'starts_at' => [$req, 'date'],
            'ends_at' => ['sometimes', 'nullable', 'date'],
            'all_day' => ['sometimes', 'boolean'],
            'location' => ['sometimes', 'nullable', 'string', 'max:300'],
            'company_id' => ['sometimes', 'nullable', 'uuid'],
            'job_id' => ['sometimes', 'nullable', 'uuid'],
            'attendees' => ['sometimes', 'array', 'max:50'],
            'attendees.*' => ['uuid'],
            'guests' => ['sometimes', 'array', 'max:20'],
            'guests.*.email' => ['required', 'email:rfc', 'max:254'],
            'guests.*.name' => ['nullable', 'string', 'max:120'],
        ]);

        return new EventInput(
            kind: $data['kind'] ?? null,
            title: isset($data['title']) ? trim((string) $data['title']) : null,
            startsAt: isset($data['starts_at']) ? CarbonImmutable::parse($data['starts_at']) : null,
            endsAt: isset($data['ends_at']) ? CarbonImmutable::parse($data['ends_at']) : null,
            allDay: isset($data['all_day']) ? (bool) $data['all_day'] : null,
            location: $data['location'] ?? null,
            companyId: $data['company_id'] ?? null,
            jobId: $data['job_id'] ?? null,
            attendees: isset($data['attendees']) ? array_values($data['attendees']) : null,
            guests: isset($data['guests']) ? array_values(array_map(fn (array $g): array => ['name' => $g['name'] ?? null, 'email' => strtolower((string) $g['email'])], $data['guests'])) : null,
        );
    }
}
