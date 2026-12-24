<?php

declare(strict_types=1);

namespace App\Modules\Hq\Http\Controllers;

use App\Modules\ControlPlane\Contracts\Cells;
use App\Modules\Hq\Models\HqDemoRequest;
use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Models\HqWebsiteAnswer;
use App\Modules\Hq\Models\HqWebsiteQuestion;
use App\Modules\Hq\Notifications\DemoRequested;
use App\Modules\Hq\Services\HqAccess;
use App\Modules\Hq\Services\HqAudit;
use App\Modules\Hq\Services\PlatformSettings;
use App\Support\Http\ProblemException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;

/**
 * The website bot in HQ (Sprint 30E, ADR-0081): what it may say, the
 * questions it couldn't answer, and the demos people booked.
 */
final readonly class WebsiteBotController
{
    public function __construct(private Cells $cells, private PlatformSettings $platform, private HqAudit $audit) {}

    /** @response array{data: array{answers: list<array{id: string, question: string, answer: string}>, questions: list<array{id: string, question: string, times: int, last_asked_at: string}>}} */
    public function index(): JsonResponse
    {
        HqAccess::authorize(self::staff(), HqAccess::CUSTOMERS_VIEW);

        return response()->json(['data' => self::state()]);
    }

    public function store(Request $request): JsonResponse
    {
        $staff = $this->manager();
        $data = self::validAnswer($request);
        $answer = HqWebsiteAnswer::create($data);
        if (isset($request['from_question']) && is_string($request['from_question'])) {
            HqWebsiteQuestion::query()->whereKey($request['from_question'])->update(['status' => 'answered']);
        }
        $this->changed('hq.website.answer.added', $answer->id, $staff);

        return response()->json(['data' => self::state()], 201);
    }

    public function update(Request $request, string $answer): JsonResponse
    {
        $staff = $this->manager();
        HqWebsiteAnswer::query()->findOrFail($answer)->update(self::validAnswer($request));
        $this->changed('hq.website.answer.changed', $answer, $staff);

        return response()->json(['data' => self::state()]);
    }

    public function destroy(string $answer): JsonResponse
    {
        $staff = $this->manager();
        HqWebsiteAnswer::query()->findOrFail($answer)->delete();
        $this->changed('hq.website.answer.removed', $answer, $staff);

        return response()->json(['data' => self::state()]);
    }

    /** "Not for the bot": hides a question from the list. */
    public function ignore(string $question): JsonResponse
    {
        $this->manager();
        HqWebsiteQuestion::query()->findOrFail($question)->update(['status' => 'ignored']);

        return response()->json(['data' => self::state()]);
    }

    /** @response array{data: list<array<string, mixed>>} */
    public function demos(): JsonResponse
    {
        HqAccess::authorize(self::staff(), HqAccess::CUSTOMERS_VIEW);

        return response()->json(['data' => HqDemoRequest::query()->orderByRaw("case when status = 'new' then 0 when status = 'booked' then 1 else 2 end")->orderBy('day')->limit(200)->get()
            ->map(fn (HqDemoRequest $d): array => $d->only(['id', 'name', 'email', 'phone', 'company', 'part', 'note', 'status']) + ['day' => $d->day->toDateString(), 'created_at' => $d->created_at->toIso8601String()])->values()->all()]);
    }

    public function demo(Request $request, string $demo): JsonResponse
    {
        $staff = self::staff();
        HqAccess::authorize($staff, HqAccess::CUSTOMERS_VIEW);
        $data = $request->validate(['status' => ['required', Rule::in(['new', 'booked', 'done', 'no_show'])]]);
        $row = HqDemoRequest::query()->findOrFail($demo);
        $row->update(['status' => $data['status']]);
        $this->audit->record('hq.website.demo.'.$data['status'], 'demo', $row->id, [], $staff);

        return response()->json(['data' => $row->only(['id', 'status'])]);
    }

    /** A cell sends a question its bot couldn't answer. */
    public function receiveQuestion(Request $request): JsonResponse
    {
        $data = $request->validate(['question' => ['required', 'string', 'max:500']]);
        $text = trim((string) $data['question']);
        $fingerprint = hash('sha256', (string) preg_replace('/\s+/', ' ', mb_strtolower(trim($text, " ?!.\t\n"))));
        $existing = HqWebsiteQuestion::query()->where('fingerprint', $fingerprint)->first();
        if ($existing !== null) {
            $existing->forceFill(['times' => $existing->times + 1, 'last_asked_at' => now(), 'status' => $existing->status === 'answered' ? 'open' : $existing->status])->save();
        } else {
            try {
                HqWebsiteQuestion::create(['fingerprint' => $fingerprint, 'question' => $text, 'last_asked_at' => now()]);
            } catch (UniqueConstraintViolationException) {
                HqWebsiteQuestion::query()->where('fingerprint', $fingerprint)->increment('times');
            }
        }

        return response()->json(['status' => 'received']);
    }

    /** A cell sends a demo booked on the website; sales hear by email. */
    public function receiveDemo(Request $request, string $demo): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'], 'email' => ['nullable', 'email:rfc', 'max:190'], 'phone' => ['nullable', 'string', 'max:20'],
            'company' => ['nullable', 'string', 'max:120'], 'day' => ['required', 'date'], 'part' => ['required', Rule::in(['morning', 'afternoon'])],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        if (HqDemoRequest::query()->whereKey($demo)->exists()) {
            return response()->json(['status' => 'received']); // a retry
        }
        $row = HqDemoRequest::create($data + ['id' => $demo, 'cell' => (string) $request->attributes->get('uwh.key_id')]);
        $to = $this->platform->value('our_whatsapp.demo_email');
        if ($to !== '' && filter_var($to, FILTER_VALIDATE_EMAIL) !== false) {
            Notification::route('mail', $to)->notify(new DemoRequested($row->name, $row->company, $row->day->toDateString(), $row->part));
        }

        return response()->json(['status' => 'received'], 201);
    }

    /** @return array{answers: list<array{id: string, question: string, answer: string}>, questions: list<array{id: string, question: string, times: int, last_asked_at: string}>} */
    private static function state(): array
    {
        return [
            'answers' => array_values(HqWebsiteAnswer::query()->orderBy('created_at')->get()->map(fn (HqWebsiteAnswer $a): array => ['id' => $a->id, 'question' => $a->question, 'answer' => $a->answer])->all()),
            'questions' => array_values(HqWebsiteQuestion::query()->where('status', 'open')->orderByDesc('times')->orderByDesc('last_asked_at')->limit(50)->get()
                ->map(fn (HqWebsiteQuestion $q): array => ['id' => $q->id, 'question' => $q->question, 'times' => $q->times, 'last_asked_at' => $q->last_asked_at->toIso8601String()])->all()),
        ];
    }

    /** @return array{question: string, answer: string} */
    private static function validAnswer(Request $request): array
    {
        $data = $request->validate(['question' => ['required', 'string', 'min:4', 'max:200'], 'answer' => ['required', 'string', 'min:4', 'max:1000'], 'from_question' => ['sometimes', 'uuid']]);

        return ['question' => trim(strip_tags((string) $data['question'])), 'answer' => trim(strip_tags((string) $data['answer']))];
    }

    private function changed(string $action, string $id, HqStaff $staff): void
    {
        $this->audit->record($action, 'website_answer', $id, [], $staff);
        $this->cells->putToAll('platform/settings', ['settings' => $this->platform->feed()]);
    }

    private function manager(): HqStaff
    {
        $staff = self::staff();
        HqAccess::authorize($staff, HqAccess::FEATURES_MANAGE);

        return $staff;
    }

    private static function staff(): HqStaff
    {
        $staff = Auth::guard('hq')->user();

        return $staff instanceof HqStaff ? $staff : throw new ProblemException(401, 'unauthenticated', 'Sign in', 'Please sign in to HQ.');
    }
}
