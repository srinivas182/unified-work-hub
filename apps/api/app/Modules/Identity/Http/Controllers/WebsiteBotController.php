<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Jobs\SendDemoRequestToHq;
use App\Modules\Identity\Notifications\DemoBooked;
use App\Modules\Identity\Services\Website\WebsiteBot;
use App\Support\Identifiers\PhoneNumber;
use App\Support\Security\DisposableEmail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** The website bot and demo booking (Sprint 30E, ADR-0081). Public, rate-limited, no account needed. */
final readonly class WebsiteBotController
{
    public function __construct(private WebsiteBot $bot) {}

    /** @response array{data: array{answer: string|null, sources: list<string>, covered: bool, suggest: list<string>}} */
    public function ask(Request $request): JsonResponse
    {
        $data = $request->validate([
            'question' => ['required', 'string', 'min:2', 'max:500'],
            'history' => ['sometimes', 'array', 'max:8'],
            'history.*.role' => ['required_with:history', Rule::in(['visitor', 'bot'])],
            'history.*.text' => ['required_with:history', 'string', 'max:800'],
        ]);
        /** @var list<array{role: 'visitor'|'bot', text: string}> $history */
        $history = array_values($data['history'] ?? []);

        return response()->json(['data' => $this->bot->ask((string) $data['question'], $history)]);
    }

    /**
     * The status page, as HQ last published it (Sprint 31B). The copy on separate storage is the one to trust when we're down.
     *
     * @response array{data: array{state?: string, regions?: list<array{name: string, state: string}>, incidents?: list<array<string, mixed>>, updated_at?: string}}
     */
    public function status(): JsonResponse
    {
        $status = json_decode((string) config('uwh.website.status', '{}'), true);

        return response()->json(['data' => is_array($status) ? $status : []]);
    }

    /**
     * Who our Information Officer is, for the privacy page (Sprint 31D).
     *
     * @response array{data: array{officer: string|null, email: string|null, deputy: string|null, registration: string|null, address: string|null}}
     */
    public function privacy(): JsonResponse
    {
        $v = static fn (string $key): ?string => ($value = trim((string) config("uwh.privacy.{$key}", ''))) !== '' ? $value : null;

        return response()->json(['data' => [
            'officer' => $v('officer_name'), 'email' => $v('officer_email'), 'deputy' => $v('deputy_name'), 'registration' => $v('registration'), 'address' => $v('address'),
        ]]);
    }

    /**
     * The next working days we take demos on, mornings and afternoons.
     *
     * @response array{data: list<array{day: string, label: string}>}
     */
    public function demoDays(): JsonResponse
    {
        return response()->json(['data' => self::days()]);
    }

    /** @status 201 */
    public function bookDemo(Request $request): JsonResponse
    {
        $days = array_column(self::days(), 'day');
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'email' => ['nullable', 'required_without:phone', 'email:rfc', 'max:190'],
            'phone' => ['nullable', 'required_without:email', new PhoneNumber],
            'company' => ['nullable', 'string', 'max:120'],
            'day' => ['required', Rule::in($days)],
            'part' => ['required', Rule::in(['morning', 'afternoon'])],
            'note' => ['nullable', 'string', 'max:500'],
            'website' => ['present', 'max:0'], // left empty by people; bots fill it in
        ]);
        if (isset($data['email']) && DisposableEmail::is((string) $data['email'])) {
            throw ValidationException::withMessages(['email' => 'Please use an email address you’ll keep, so we can confirm the time.']);
        }
        $request = [
            'name' => trim(strip_tags((string) $data['name'])),
            'email' => isset($data['email']) ? mb_strtolower(trim((string) $data['email'])) : null,
            'phone' => isset($data['phone']) ? (string) $data['phone'] : null,
            'company' => isset($data['company']) ? trim(strip_tags((string) $data['company'])) : null,
            'day' => (string) $data['day'],
            'part' => (string) $data['part'],
            'note' => isset($data['note']) ? trim(strip_tags((string) $data['note'])) : null,
        ];
        SendDemoRequestToHq::dispatch((string) Str::uuid7(), $request);
        $when = Carbon::parse($request['day'])->isoFormat('dddd D MMMM').($request['part'] === 'morning' ? ', in the morning' : ', in the afternoon');
        if ($request['email'] !== null) {
            Notification::route('mail', $request['email'])->notify(new DemoBooked($request['name'], $when));
        }

        return response()->json(['message' => "Booked for {$when}. We’ll confirm the exact time within one working day."], 201);
    }

    /** @return list<array{day: string, label: string}> */
    private static function days(): array
    {
        $day = Carbon::now('Africa/Johannesburg')->startOfDay()->addDay();
        $out = [];
        while (count($out) < 5) {
            if (! $day->isWeekend()) {
                $out[] = ['day' => $day->toDateString(), 'label' => $day->isoFormat('ddd D MMM')];
            }
            $day->addDay();
        }

        return $out;
    }
}
