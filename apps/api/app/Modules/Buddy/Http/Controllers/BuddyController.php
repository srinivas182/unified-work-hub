<?php

declare(strict_types=1);

namespace App\Modules\Buddy\Http\Controllers;

use App\Modules\Buddy\Models\BuddySetting;
use App\Modules\Buddy\Services\Buddy;
use App\Modules\Buddy\Services\BuddySettings;
use App\Support\Ai\Transcriber;
use App\Support\Http\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** My Buddy (Sprint 47B, ADR-0136): talk, confirm or cancel drafts, voice, the assistant's name and look. */
final readonly class BuddyController
{
    public function __construct(private Buddy $buddy, private BuddySettings $settings) {}

    /**
     * The assistant for me: who it is here, and my recent conversations.
     *
     * @response array{data: array{persona: array{name: string, avatar: string, tone: string, language: string, nickname: string|null, whatsapp: bool}, recent: list<array{id: string, title: string|null, channel: string, updated_at: string}>, can_manage: bool, options: array{avatars: list<string>, tones: list<string>, languages: array<string, string>}}}
     */
    public function show(Request $request): JsonResponse
    {
        $company = self::company($request);

        return response()->json(['data' => ['persona' => $this->buddy->persona($company), 'recent' => $this->buddy->recent(),
            'can_manage' => Gate::allows('buddy.settings.manage', $company),
            'options' => ['avatars' => BuddySetting::AVATARS, 'tones' => BuddySetting::TONES, 'languages' => BuddySetting::LANGUAGES]]]);
    }

    public function conversation(string $conversation): JsonResponse
    {
        return response()->json(['data' => $this->buddy->conversation($conversation)]);
    }

    public function message(Request $request): JsonResponse
    {
        $d = $request->validate(['text' => ['required', 'string', 'min:1', 'max:2000'], 'conversation_id' => ['nullable', 'uuid'], 'company_id' => ['nullable', 'uuid'], 'channel' => ['sometimes', Rule::in(['app', 'phone', 'whatsapp'])]]);

        return response()->json(['data' => $this->buddy->talk($request, (string) $d['text'], isset($d['conversation_id']) ? (string) $d['conversation_id'] : null,
            isset($d['company_id']) ? (string) $d['company_id'] : null, (string) ($d['channel'] ?? 'app'))]);
    }

    /** Speak instead of typing: the recording is turned into words and sent like a message. */
    public function voice(Request $request, Transcriber $transcriber): JsonResponse
    {
        $d = $request->validate(['audio' => ['required', 'file', 'max:10240', 'mimetypes:audio/webm,audio/ogg,audio/mpeg,audio/mp4,audio/wav,audio/x-m4a,video/webm'], 'conversation_id' => ['nullable', 'uuid'], 'company_id' => ['nullable', 'uuid'], 'channel' => ['sometimes', Rule::in(['app', 'phone'])]]);
        if (! $transcriber->available()) {
            throw new ProblemException(503, 'voice-unavailable', 'Voice isn’t set up', 'Typing works; voice needs the transcription key in Platform keys.');
        }
        $file = $request->file('audio');
        $text = $transcriber->transcribe((string) $file?->get(), (string) $file?->getClientOriginalName(), (string) $file?->getMimeType());

        return response()->json(['data' => ['heard' => $text] + $this->buddy->talk($request, $text, isset($d['conversation_id']) ? (string) $d['conversation_id'] : null,
            isset($d['company_id']) ? (string) $d['company_id'] : null, (string) ($d['channel'] ?? 'app'))]);
    }

    public function confirm(Request $request, string $plan): JsonResponse
    {
        return response()->json(['data' => $this->buddy->confirm($request, $plan)]);
    }

    public function cancel(string $plan): JsonResponse
    {
        return response()->json(['data' => $this->buddy->cancel($plan)]);
    }

    public function nickname(Request $request): JsonResponse
    {
        $d = $request->validate(['nickname' => ['nullable', 'string', 'max:40']]);
        $this->settings->nickname(isset($d['nickname']) ? (string) $d['nickname'] : null);

        return response()->json(['data' => $this->buddy->persona(self::company($request))]);
    }

    public function settings(Request $request): JsonResponse
    {
        $d = $request->validate(['company_id' => ['nullable', 'uuid'], 'name' => ['required', 'string', 'min:2', 'max:40'], 'avatar' => ['required', Rule::in(BuddySetting::AVATARS)],
            'tone' => ['required', Rule::in(BuddySetting::TONES)], 'language' => ['required', Rule::in(array_keys(BuddySetting::LANGUAGES))], 'whatsapp' => ['sometimes', 'boolean']]);
        $company = isset($d['company_id']) ? (string) $d['company_id'] : null;
        $company === null ? Gate::authorize('buddy.settings.manage') : Gate::authorize('buddy.settings.manage', $company);

        /** @var array{name: string, avatar: string, tone: string, language: string, whatsapp?: bool} $d */
        return response()->json(['data' => $this->settings->save($company, $d)]);
    }

    private static function company(Request $request): ?string
    {
        $c = $request->query('company_id');

        return is_string($c) && preg_match('/^[0-9a-f-]{36}$/', $c) === 1 ? $c : null;
    }
}
