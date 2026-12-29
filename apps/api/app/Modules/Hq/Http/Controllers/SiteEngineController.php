<?php

declare(strict_types=1);

namespace App\Modules\Hq\Http\Controllers;

use App\Modules\Hq\Models\HqSiteTopic;
use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Services\HqAccess;
use App\Modules\Hq\Services\SiteEngine;
use App\Modules\Hq\Services\SitePages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** HQ → Website → Content engine: settings, the topic queue and "draft one now" (Sprint 55D, ADR-0156). */
final readonly class SiteEngineController
{
    public function __construct(private SiteEngine $engine) {}

    public function show(): JsonResponse
    {
        self::authorize();
        $this->engine->ensureTopicsWithoutAi();

        return response()->json(['data' => $this->state()]);
    }

    public function update(Request $request): JsonResponse
    {
        $staff = self::authorize();
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'pages_per_day' => ['required', 'integer', 'min:0', 'max:10'],
            'blogs_per_day' => ['required', 'integer', 'min:0', 'max:10'],
            'guidance' => ['present', 'nullable', 'string', 'max:2000'],
        ]);
        $this->engine->saveSettings(['enabled' => (bool) $data['enabled'], 'pages_per_day' => (int) $data['pages_per_day'],
            'blogs_per_day' => (int) $data['blogs_per_day'], 'guidance' => (string) ($data['guidance'] ?? '')], $staff);

        return response()->json(['data' => $this->state()]);
    }

    public function addTopic(Request $request): JsonResponse
    {
        self::authorize();
        $data = $request->validate([
            'kind' => ['required', Rule::in(['page', 'blog'])],
            'topic' => ['required', 'string', 'min:5', 'max:200'],
            'keyword' => ['nullable', 'string', 'max:120'],
        ]);
        HqSiteTopic::query()->create(['kind' => (string) $data['kind'], 'topic' => strip_tags((string) $data['topic']),
            'keyword' => isset($data['keyword']) ? strip_tags((string) $data['keyword']) : null, 'source' => 'human']);

        return response()->json(['data' => $this->state()], 201);
    }

    public function removeTopic(HqSiteTopic $topic): JsonResponse
    {
        self::authorize();
        $topic->update(['status' => 'skipped']);

        return response()->json(['data' => $this->state()]);
    }

    public function draftNow(Request $request): JsonResponse
    {
        $staff = self::authorize();
        $data = $request->validate(['kind' => ['required', Rule::in(['page', 'blog'])], 'topic_id' => ['nullable', 'uuid']]);
        $topic = isset($data['topic_id']) ? HqSiteTopic::query()->where('status', 'queued')->findOrFail((string) $data['topic_id']) : null;
        $page = $this->engine->draftOne((string) $data['kind'], $topic, $staff);

        return response()->json(['data' => SitePages::present($page, true)], 201);
    }

    /** @return array<string, mixed> */
    private function state(): array
    {
        $topics = HqSiteTopic::query()->where('status', 'queued')->orderBy('created_at')->limit(100)->get()
            ->map(fn (HqSiteTopic $t): array => ['id' => $t->id, 'kind' => $t->kind, 'topic' => $t->topic, 'keyword' => $t->keyword, 'source' => $t->source])->values()->all();

        return ['settings' => $this->engine->settings(), 'available' => $this->engine->available(), 'topics' => $topics];
    }

    private static function authorize(): HqStaff
    {
        $staff = Auth::guard('hq')->user();
        abort_unless($staff instanceof HqStaff, 401);
        HqAccess::authorize($staff, HqAccess::SITE_MANAGE);

        return $staff;
    }
}
