<?php

declare(strict_types=1);

namespace App\Modules\Chat\Http\Presenters;

use App\Modules\Chat\Models\ChatMessage;
use App\Modules\Chat\Models\Room;
use App\Modules\Identity\Contracts\People;

final readonly class ChatPresenter
{
    public function __construct(private People $people) {}

    /**
     * @param  iterable<Room>  $rooms
     * @param  array<string, int>  $unread
     * @param  array<string, ChatMessage>  $latest
     * @return list<array<string, mixed>>
     */
    public function rooms(iterable $rooms, array $unread, string $me, array $latest = []): array
    {
        $list = [];
        $ids = [];
        foreach ($rooms as $room) {
            $list[] = $room;
            foreach ($room->members as $id) {
                $ids[$id] = true;
            }
        }
        $names = $this->people->names(array_keys($ids));

        return array_map(fn (Room $r): array => $this->room($r, $names, $me, $unread[$r->id] ?? 0) + [
            'last_message' => isset($latest[$r->id]) ? $this->preview($latest[$r->id], $names, $me) : null,
        ], $list);
    }

    /**
     * @param  array<string, string>  $names
     * @return array<string, mixed>
     */
    public function room(Room $room, array $names, string $me, int $unread = 0): array
    {
        $others = array_values(array_diff($room->members, [$me]));

        return [
            'id' => $room->id,
            'kind' => $room->kind,
            // A direct chat is called after the other person.
            'name' => $room->kind === 'direct' ? ($names[$others[0] ?? ''] ?? 'Former colleague') : $room->name,
            'members' => array_map(fn (string $id): array => ['id' => $id, 'name' => $names[$id] ?? null], $room->members),
            'muted' => in_array($me, $room->muted, true),
            'unread' => $unread,
            'can_change' => $room->kind === 'group' && $room->created_by === $me,
            'last_message_at' => $room->last_message_at?->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, string>  $names
     * @return array{body: string, author: string|null, mine: bool, at: string|null}
     */
    private function preview(ChatMessage $m, array $names, string $me): array
    {
        $text = $m->deleted_at !== null ? 'Message removed' : (string) preg_replace('/@\[([^\]]+)\]\([0-9a-f-]{36}\)/', '@$1', $m->body);

        return [
            'body' => mb_strimwidth($text, 0, 80, '…'),
            'author' => $m->author_id === $me ? null : ($names[$m->author_id] ?? null),
            'mine' => $m->author_id === $me,
            'at' => $m->created_at?->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, list<array{emoji: string, count: int, mine: bool, names: list<string>}>>  $reactions
     * @param  array<string, ChatMessage>  $replies
     * @return array<string, mixed>
     */
    public function message(ChatMessage $m, string $me, array $reactions = [], array $replies = []): array
    {
        $reply = $m->reply_to_id !== null ? ($replies[$m->reply_to_id] ?? null) : null;

        return [
            'reply_to' => $reply === null ? null : [
                'id' => $reply->id,
                'author_id' => $reply->author_id,
                'body' => $reply->deleted_at === null ? mb_strimwidth($reply->body, 0, 120, '…') : null,
            ],
            'reactions' => $reactions[$m->id] ?? [],
            'id' => $m->id,
            'author_id' => $m->author_id,
            'mine' => $m->author_id === $me,
            'body' => $m->deleted_at === null ? $m->body : null,
            'deleted' => $m->deleted_at !== null,
            'edited' => $m->edited_at !== null,
            'created_at' => $m->created_at?->toIso8601String(),
        ];
    }
}
