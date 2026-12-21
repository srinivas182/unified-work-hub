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
     * @return list<array<string, mixed>>
     */
    public function rooms(iterable $rooms, array $unread, string $me): array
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

        return array_map(fn (Room $r): array => $this->room($r, $names, $me, $unread[$r->id] ?? 0), $list);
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

    /** @return array<string, mixed> */
    public function message(ChatMessage $m, string $me): array
    {
        return [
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
