<?php

declare(strict_types=1);

namespace App\Modules\Chat\Http\Controllers;

use App\Modules\Chat\Http\Presenters\ChatPresenter;
use App\Modules\Chat\Models\ChatMessage;
use App\Modules\Chat\Services\ChatService;
use App\Modules\Identity\Contracts\People;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Team chat: direct and group chats, private to their members. */
final readonly class ChatController
{
    public function __construct(private ChatService $chat, private ChatPresenter $presenter, private People $people) {}

    /**
     * Your chats, newest first, with unread counts.
     *
     * @response array{data: list<array<string, mixed>>}
     */
    public function index(): JsonResponse
    {
        $rooms = $this->chat->rooms();

        return response()->json(['data' => $this->presenter->rooms($rooms, $this->chat->state(array_values($rooms->map(fn ($r): string => $r->id)->all())), $this->chat->me())]);
    }

    /**
     * People you can chat with.
     *
     * @response array{data: list<array{id: string, name: string}>}
     */
    public function people(): JsonResponse
    {
        $this->chat->assertCanChat();
        $me = $this->chat->me();

        return response()->json(['data' => array_values(array_filter($this->people->colleagues(), fn (array $p): bool => $p['id'] !== $me))]);
    }

    /** Start (or reopen) a direct chat with `user_id`, or a group chat with `name` and `member_ids`. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['required', 'in:direct,group'],
            'user_id' => ['required_if:kind,direct', 'nullable', 'uuid'],
            'name' => ['required_if:kind,group', 'nullable', 'string', 'max:80'],
            'member_ids' => ['required_if:kind,group', 'array', 'max:250'],
            'member_ids.*' => ['uuid'],
        ]);
        $room = $data['kind'] === 'direct'
            ? $this->chat->direct((string) $data['user_id'])
            : $this->chat->group((string) $data['name'], array_values($data['member_ids'] ?? []));
        $names = $this->people->names($room->members);

        return response()->json(['data' => $this->presenter->room($room, $names, $this->chat->me())], $room->wasRecentlyCreated ? 201 : 200);
    }

    /** Rename, add or remove people (the chat's starter), leave (`remove: [your id]`), or mute. */
    public function update(Request $request, string $room): JsonResponse|Response
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:80'],
            'add' => ['sometimes', 'array', 'max:250'],
            'add.*' => ['uuid'],
            'remove' => ['sometimes', 'array', 'max:250'],
            'remove.*' => ['uuid'],
            'muted' => ['sometimes', 'boolean'],
        ]);
        $model = $this->chat->room($room);
        if (isset($data['muted'])) {
            $this->chat->setMuted($model, (bool) $data['muted']);
        }
        if (isset($data['name']) || isset($data['add']) || isset($data['remove'])) {
            $model = $this->chat->change($model, $data['name'] ?? null, array_values($data['add'] ?? []), array_values($data['remove'] ?? []));
            if ($model === null) {
                return response()->noContent();
            }
        }

        return response()->json(['data' => $this->presenter->room($model, $this->people->names($model->members), $this->chat->me())]);
    }

    /**
     * Messages, oldest first (50 at a time; `before` = a message id for older ones).
     *
     * @response array{data: list<array<string, mixed>>}
     */
    public function messages(Request $request, string $room): JsonResponse
    {
        $request->validate(['before' => ['nullable', 'uuid']]);
        $model = $this->chat->room($room);
        $before = $request->query('before');
        $me = $this->chat->me();

        return response()->json(['data' => $this->chat->messages($model, is_string($before) ? $before : null)
            ->map(fn (ChatMessage $m): array => $this->presenter->message($m, $me))->values()->all()]);
    }

    /** Send a message. Mention people as @[Name](user id). */
    public function send(Request $request, string $room): JsonResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);
        $message = $this->chat->send($this->chat->room($room), $data['body']);

        return response()->json(['data' => $this->presenter->message($message, $this->chat->me())], 201);
    }

    public function read(string $room): Response
    {
        $this->chat->read($this->chat->room($room));

        return response()->noContent();
    }

    /** Change your message (for 15 minutes). */
    public function edit(Request $request, string $message): JsonResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);

        return response()->json(['data' => $this->presenter->message($this->chat->edit($message, $data['body']), $this->chat->me())]);
    }

    public function destroy(string $message): Response
    {
        $this->chat->delete($message);

        return response()->noContent();
    }
}
