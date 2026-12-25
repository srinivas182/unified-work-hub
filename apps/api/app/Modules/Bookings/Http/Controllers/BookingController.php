<?php

declare(strict_types=1);

namespace App\Modules\Bookings\Http\Controllers;

use App\Modules\Bookings\Services\Bookings;
use App\Modules\Bookings\Services\Setup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** Bookings: the team's side and the public booking page (Sprint 43A, ADR-0121). */
final readonly class BookingController
{
    public function __construct(private Bookings $bookings, private Setup $setup) {}

    public function setup(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->setup->show((string) $request->validate(['company_id' => ['required', 'uuid']])['company_id'])]);
    }

    public function savePage(Request $request): JsonResponse
    {
        $d = $request->validate(['company_id' => ['required', 'uuid'], 'enabled' => ['sometimes', 'boolean'], 'hours' => ['sometimes', 'array'], 'notice_hours' => ['sometimes', 'integer', 'min:0', 'max:168'],
            'days_ahead' => ['sometimes', 'integer', 'min:1', 'max:365'], 'choose_staff' => ['sometimes', 'boolean'], 'phone_required' => ['sometimes', 'boolean'],
            'intro' => ['sometimes', 'nullable', 'string', 'max:500']]);

        return response()->json(['data' => $this->setup->savePage((string) $d['company_id'], $d)]);
    }

    public function saveService(Request $request, ?string $service = null): JsonResponse
    {
        $d = $request->validate(['company_id' => ['required', 'uuid'], 'name' => [$service === null ? 'required' : 'sometimes', 'string', 'min:2', 'max:80'],
            'description' => ['sometimes', 'nullable', 'string', 'max:300'], 'minutes' => ['sometimes', 'integer', 'min:5', 'max:720'], 'buffer_minutes' => ['sometimes', 'integer', 'min:0', 'max:240'],
            'price_minor' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000000'], 'place' => ['sometimes', Rule::in(['ours', 'theirs'])],
            'staff_ids' => ['sometimes', 'array', 'max:100'], 'staff_ids.*' => ['uuid'], 'active' => ['sometimes', 'boolean']]);

        return response()->json(['data' => $this->setup->saveService((string) $d['company_id'], $service, $d)], $service === null ? 201 : 200);
    }

    public function index(Request $request): JsonResponse
    {
        $d = $request->validate(['company_id' => ['required', 'uuid'], 'from' => ['nullable', 'date_format:Y-m-d'], 'days' => ['nullable', 'integer', 'min:1', 'max:62']]);

        return response()->json(['data' => $this->bookings->list((string) $d['company_id'], (string) ($d['from'] ?? Carbon::now(Bookings::TZ)->toDateString()), (int) ($d['days'] ?? 14))]);
    }

    public function slots(Request $request): JsonResponse
    {
        $d = $request->validate(['company_id' => ['required', 'uuid'], 'service_id' => ['required', 'uuid'], 'date' => ['nullable', 'date_format:Y-m-d'], 'staff_id' => ['nullable', 'uuid']]);

        return response()->json(['data' => $this->bookings->publicSlots((string) $d['company_id'], (string) $d['service_id'], $d['date'] ?? null, $d['staff_id'] ?? null)]);
    }

    public function bookForClient(Request $request): JsonResponse
    {
        $d = $request->validate(['company_id' => ['required', 'uuid'], ...self::bookingRules()]);

        return response()->json(['data' => $this->bookings->bookForClient((string) $d['company_id'], self::bookingInput($d), $request->getSchemeAndHttpHost())], 201);
    }

    public function cancel(string $booking): Response
    {
        $this->bookings->cancelByStaff($booking);

        return response()->noContent();
    }

    // The public side (no account; the page is only there when the company switched it on).

    public function page(string $company): JsonResponse
    {
        return response()->json(['data' => $this->bookings->publicPage($company)]);
    }

    public function publicSlots(Request $request, string $company): JsonResponse
    {
        $d = $request->validate(['service_id' => ['required', 'uuid'], 'date' => ['nullable', 'date_format:Y-m-d'], 'staff_id' => ['nullable', 'uuid']]);

        return response()->json(['data' => $this->bookings->publicSlots($company, (string) $d['service_id'], $d['date'] ?? null, $d['staff_id'] ?? null)]);
    }

    public function book(Request $request, string $company): JsonResponse
    {
        $d = $request->validate([...self::bookingRules(), 'website' => ['nullable', 'prohibited']]); // "website" is a field only robots fill in

        return response()->json(['data' => $this->bookings->bookOnline($company, self::bookingInput($d), $request->getSchemeAndHttpHost())], 201);
    }

    public function manage(string $token): JsonResponse
    {
        return response()->json(['data' => $this->bookings->byToken($token)]);
    }

    public function cancelByClient(string $token): JsonResponse
    {
        return response()->json(['data' => $this->bookings->cancelByToken($token)]);
    }

    public function moveByClient(Request $request, string $token): JsonResponse
    {
        return response()->json(['data' => $this->bookings->moveByToken($token, (string) $request->validate(['at' => ['required', 'date']])['at'])]);
    }

    /** @return array<string, list<mixed>> */
    private static function bookingRules(): array
    {
        return ['service_id' => ['required', 'uuid'], 'at' => ['required', 'date'], 'staff_id' => ['nullable', 'uuid'], 'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['nullable', 'email:rfc', 'max:190'], 'phone' => ['nullable', 'string', 'max:30', 'regex:/^[+0-9 ()-]{6,30}$/'], 'address' => ['nullable', 'string', 'max:200'],
            'note' => ['nullable', 'string', 'max:500']];
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array{service_id: string, at: string, staff_id: string|null, name: string, email: string|null, phone: string|null, address: string|null, note: string|null}
     */
    private static function bookingInput(array $d): array
    {
        $s = static fn (string $k): ?string => isset($d[$k]) && is_string($d[$k]) && trim($d[$k]) !== '' ? (string) $d[$k] : null;

        return ['service_id' => (string) $d['service_id'], 'at' => (string) $d['at'], 'staff_id' => $s('staff_id'), 'name' => (string) $d['name'], 'email' => $s('email'),
            'phone' => $s('phone'), 'address' => $s('address'), 'note' => $s('note')];
    }
}
