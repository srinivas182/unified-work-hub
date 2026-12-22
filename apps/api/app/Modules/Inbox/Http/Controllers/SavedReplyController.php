<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Http\Controllers;

use App\Modules\Inbox\Models\SavedReply;
use App\Modules\Inbox\Services\SavedReplies;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Saved replies: type "/" while replying to insert one (Sprint 20E). */
final readonly class SavedReplyController
{
    public function __construct(private SavedReplies $replies) {}

    /**
     * Saved replies you can use.
     *
     * @response array{data: list<array{id: string, company_id: string|null, shortcut: string, title: string, body: string, times_used: int}>, placeholders: list<string>}
     */
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => $this->replies->usable()->map(fn (SavedReply $r): array => self::present($r))->values()->all(),
            'placeholders' => SavedReplies::PLACEHOLDERS,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'company_id' => ['nullable', 'uuid'],
            'shortcut' => ['required', 'string', 'max:30', 'regex:/^[a-z0-9-]+$/'],
            'title' => ['required', 'string', 'max:80'],
            'body' => ['required', 'string', 'max:5000'],
        ]);

        return response()->json(['data' => self::present($this->replies->create([
            'company_id' => isset($data['company_id']) ? (string) $data['company_id'] : null,
            'shortcut' => (string) $data['shortcut'],
            'title' => (string) $data['title'],
            'body' => (string) $data['body'],
        ]))], 201);
    }

    public function update(Request $request, string $reply): JsonResponse
    {
        $data = $request->validate([
            'shortcut' => ['sometimes', 'string', 'max:30', 'regex:/^[a-z0-9-]+$/'],
            'title' => ['sometimes', 'string', 'max:80'],
            'body' => ['sometimes', 'string', 'max:5000'],
        ]);
        $changes = [];
        foreach (['shortcut', 'title', 'body'] as $key) {
            if (isset($data[$key])) {
                $changes[$key] = (string) $data[$key];
            }
        }

        return response()->json(['data' => self::present($this->replies->update($reply, $changes))]);
    }

    public function destroy(string $reply): Response
    {
        $this->replies->delete($reply);

        return response()->noContent();
    }

    /** Counts a use, so the most used come first. */
    public function used(string $reply): Response
    {
        $this->replies->used($reply);

        return response()->noContent();
    }

    /** @return array{id: string, company_id: string|null, shortcut: string, title: string, body: string, times_used: int} */
    private static function present(SavedReply $r): array
    {
        return ['id' => $r->id, 'company_id' => $r->company_id, 'shortcut' => $r->shortcut, 'title' => $r->title, 'body' => $r->body, 'times_used' => $r->times_used];
    }
}
