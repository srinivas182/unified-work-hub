<?php

declare(strict_types=1);

namespace App\Modules\Calendar\Http\Requests;

use App\Modules\Calendar\Data\EventInput;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Booking or changing a calendar event. Kept in a form request so the API
 * description (and My Buddy, which books appointments from it) knows every
 * field: when it starts and ends, who is invited, where, and for which job.
 */
class EventRequest extends FormRequest
{
    protected bool $creating = true;

    public function authorize(): bool
    {
        return true; // who may book or change what is checked by the schedule service
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        $req = $this->creating ? 'required' : 'sometimes';

        return [
            'kind' => [$this->creating ? 'nullable' : 'sometimes', 'in:meeting,site_visit'],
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
        ];
    }

    public function toInput(): EventInput
    {
        $data = $this->validated();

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
