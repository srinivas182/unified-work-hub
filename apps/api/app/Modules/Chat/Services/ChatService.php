<?php

declare(strict_types=1);

namespace App\Modules\Chat\Services;

use App\Modules\Chat\Broadcasts\ChatActivity;
use App\Modules\Chat\Events\ChatMessageSent;
use App\Modules\Chat\Models\ChatMessage;
use App\Modules\Chat\Models\ChatReaction;
use App\Modules\Chat\Models\ChatRead;
use App\Modules\Chat\Models\Room;
use App\Modules\Chat\Notifications\NewChatMessage;
use App\Modules\Identity\Contracts\Access;
use App\Modules\Identity\Contracts\People;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Http\ProblemException;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Team chat (ADR-0024): direct chats between two colleagues and group chats.
 * The database already hides chats from non-members; these checks give
 * clear answers and keep guests out.
 */
final readonly class ChatService
{
    public const PERMISSION = 'chat.message.send';

    private const EDIT_MINUTES = 15;

    public function __construct(
        private Access $access,
        private People $people,
        private Organisations $organisations,
        private AuthFactory $auth,
    ) {}

    public function me(): string
    {
        $id = $this->auth->guard()->id();

        return $id === null ? throw new \LogicException('Not signed in.') : (string) $id;
    }

    public function assertCanChat(): void
    {
        if (! $this->access->allowsGroupWide(self::PERMISSION) && $this->access->companiesWhere(self::PERMISSION) === []) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'Chat is for your team. Guests can talk to you on the jobs shared with them.');
        }
    }

    /** @return Collection<int, Room> */
    public function rooms(): Collection
    {
        $this->assertCanChat();

        return Room::query()->orderByDesc('last_message_at')->orderByDesc('created_at')->limit(200)->get();
    }

    public function room(string $id): Room
    {
        $this->assertCanChat();

        return Room::query()->find($id) ?? throw new ProblemException(404, 'not-found', 'Not found', 'This chat doesn’t exist or you’re not in it.');
    }

    public function direct(string $otherId): Room
    {
        $this->assertCanChat();
        $me = $this->me();
        if ($otherId === $me || ! $this->people->isColleague($otherId)) {
            throw new ProblemException(422, 'not-a-colleague', 'Can’t chat with them', 'You can chat with people on your team.');
        }
        $key = implode(':', [min($me, $otherId), max($me, $otherId)]);

        return Room::query()->where('direct_key', $key)->first()
            ?? Room::create(['kind' => 'direct', 'direct_key' => $key, 'created_by' => $me, 'members' => [$me, $otherId]]);
    }

    /** @param list<string> $memberIds */
    public function group(string $name, array $memberIds): Room
    {
        $this->assertCanChat();
        $me = $this->me();
        $members = $this->checkedMembers([$me, ...$memberIds]);

        return Room::create(['kind' => 'group', 'name' => $name, 'created_by' => $me, 'members' => $members]);
    }

    /**
     * Rename, add or remove people (the chat's creator), or leave (anyone).
     *
     * @param  list<string>  $add
     * @param  list<string>  $remove
     */
    public function change(Room $room, ?string $name, array $add, array $remove): ?Room
    {
        $me = $this->me();
        if ($room->kind !== 'group') {
            throw new ProblemException(422, 'direct-chat', 'This is a direct chat', 'Start a group chat to talk with more people.');
        }
        $leavingOnly = $name === null && $add === [] && $remove === [$me];
        if (! $leavingOnly && $room->created_by !== $me) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'Only the person who started this chat can change it. You can leave it.');
        }
        if (! $leavingOnly && in_array($me, $remove, true)) {
            throw new ProblemException(422, 'leave-separately', 'Leave separately', 'Change the chat first, then leave it.');
        }
        $members = array_values(array_diff([...$room->members, ...$this->checkedMembers($add, false)], $remove));
        $room->fill(array_filter(['name' => $name], fn ($v) => $v !== null));
        $room->members = $members;
        if ($leavingOnly) {
            // The members-only policy would refuse an update that removes us; chat_leave() does it safely.
            DB::select('select chat_leave(?)', [$room->id]);

            return null;
        }
        $room->save();

        return $room;
    }

    /** @return Collection<int, ChatMessage> */
    public function messages(Room $room, ?string $before, int $limit = 50): Collection
    {
        $query = $room->messages()->orderByDesc('created_at')->orderByDesc('id')->limit($limit);
        if ($before !== null) {
            $pivot = ChatMessage::query()->find($before);
            if ($pivot !== null) {
                $query->where('created_at', '<', $pivot->created_at);
            }
        }

        return $query->get()->reverse()->values();
    }

    public function send(Room $room, string $body, ?string $replyTo = null): ChatMessage
    {
        $me = $this->me();
        if ($replyTo !== null && ! ChatMessage::query()->whereKey($replyTo)->where('room_id', $room->id)->exists()) {
            throw new ProblemException(422, 'reply-not-found', 'Can’t reply to that', 'That message isn’t in this chat.');
        }
        $message = DB::transaction(function () use ($room, $body, $me, $replyTo): ChatMessage {
            $message = ChatMessage::create(['room_id' => $room->id, 'author_id' => $me, 'body' => $body, 'reply_to_id' => $replyTo]);
            $room->forceFill(['last_message_at' => now()])->save();
            $this->markRead($room, $me);

            return $message;
        });
        ChatMessageSent::dispatch($room->group_id, $room->id, $message->id, $me, $room->members);
        broadcast(new ChatActivity($room->id, $message->id, $room->members));
        $this->notify($room, $message, $body);

        return $message;
    }

    public function edit(string $messageId, string $body): ChatMessage
    {
        $message = $this->ownMessage($messageId);
        if ($message->created_at !== null && $message->created_at->lt(now()->subMinutes(self::EDIT_MINUTES))) {
            throw new ProblemException(409, 'too-late', 'Too late to edit', 'Messages can be changed for 15 minutes. Send a new one instead.');
        }
        $message->forceFill(['body' => $body, 'edited_at' => now()])->save();

        return $message;
    }

    public function delete(string $messageId): void
    {
        $this->ownMessage($messageId)->forceFill(['body' => '', 'deleted_at' => now()])->save();
    }

    /**
     * Puts an emoji on a message, or takes it off again.
     *
     * @return bool whether the emoji is on now
     */
    public function react(string $messageId, string $emoji): bool
    {
        if (! in_array($emoji, ChatReaction::EMOJI, true)) {
            throw new ProblemException(422, 'emoji-not-allowed', 'Pick another emoji', 'Use one of the quick reactions.');
        }
        $message = ChatMessage::query()->whereNull('deleted_at')->find($messageId)
            ?? throw new ProblemException(404, 'not-found', 'Not found', 'That message isn’t in your chats.');
        $me = $this->me();
        $existing = ChatReaction::query()->where('message_id', $message->id)->where('user_id', $me)->where('emoji', $emoji);
        if ($existing->exists()) {
            $existing->delete();
            $on = false;
        } else {
            ChatReaction::create(['message_id' => $message->id, 'user_id' => $me, 'emoji' => $emoji]);
            $on = true;
        }
        $room = $this->room($message->room_id);
        broadcast(new ChatActivity($room->id, $message->id, $room->members));

        return $on;
    }

    /**
     * Reactions on these messages, grouped by emoji.
     *
     * @param  list<string>  $messageIds
     * @return array<string, list<array{emoji: string, count: int, mine: bool, names: list<string>}>>
     */
    public function reactions(array $messageIds): array
    {
        if ($messageIds === []) {
            return [];
        }
        $me = $this->me();
        $rows = ChatReaction::query()->whereIn('message_id', $messageIds)->orderBy('created_at')->get(['message_id', 'user_id', 'emoji']);
        $names = $this->people->names(array_values(array_unique($rows->pluck('user_id')->all())));
        $out = [];
        foreach ($rows->groupBy('message_id') as $messageId => $forMessage) {
            foreach ($forMessage->groupBy('emoji') as $emoji => $group) {
                $out[(string) $messageId][] = [
                    'emoji' => (string) $emoji,
                    'count' => $group->count(),
                    'mine' => $group->contains('user_id', $me),
                    'names' => array_values(array_map(fn (string $id): string => $names[$id] ?? 'Someone', $group->pluck('user_id')->all())),
                ];
            }
        }

        return $out;
    }

    /**
     * How far each other member has read (for seen ticks).
     *
     * @return list<array{user_id: string, last_read_at: string}>
     */
    public function readsOf(Room $room): array
    {
        $me = $this->me();

        return array_values(ChatRead::query()->where('room_id', $room->id)->where('user_id', '!=', $me)->whereNotNull('last_read_at')->get()
            ->map(fn (ChatRead $r): array => ['user_id' => $r->user_id, 'last_read_at' => (string) $r->last_read_at?->toIso8601String()])
            ->all());
    }

    /**
     * The newest message in each chat, for the list of chats.
     *
     * @param  list<string>  $roomIds
     * @return array<string, ChatMessage>
     */
    public function latest(array $roomIds): array
    {
        if ($roomIds === []) {
            return [];
        }
        $rows = ChatMessage::query()->whereIn('room_id', $roomIds)
            ->select(['id', 'room_id', 'author_id', 'body', 'deleted_at', 'created_at'])
            ->distinct('room_id')->orderBy('room_id')->orderByDesc('created_at')->orderByDesc('id')->get();

        return $rows->keyBy('room_id')->all();
    }

    public function read(Room $room): void
    {
        $this->markRead($room, $this->me());
    }

    public function setMuted(Room $room, bool $muted): void
    {
        $me = $this->me();
        $room->muted = $muted ? [...$room->muted, $me] : array_values(array_diff($room->muted, [$me]));
        $room->save();
    }

    /**
     * Unread counts for the person's chats.
     *
     * @param  list<string>  $roomIds
     * @return array<string, int>
     */
    public function state(array $roomIds): array
    {
        if ($roomIds === []) {
            return [];
        }
        $me = $this->me();
        $reads = ChatRead::query()->whereIn('room_id', $roomIds)->where('user_id', $me)->get()->keyBy('room_id');
        $state = [];
        foreach ($roomIds as $id) {
            $read = $reads->get($id);
            $query = ChatMessage::query()->where('room_id', $id)->where('author_id', '!=', $me)->whereNull('deleted_at');
            if ($read?->last_read_at !== null) {
                $query->where('created_at', '>', $read->last_read_at);
            }
            $state[$id] = min(99, $query->count());
        }

        return $state;
    }

    private function markRead(Room $room, string $userId): void
    {
        ChatRead::query()->updateOrInsert(['room_id' => $room->id, 'user_id' => $userId], ['group_id' => $room->group_id, 'last_read_at' => now()]);
    }

    private function ownMessage(string $id): ChatMessage
    {
        $message = ChatMessage::query()->whereNull('deleted_at')->find($id)
            ?? throw new ProblemException(404, 'not-found', 'Not found', 'This message doesn’t exist.');
        if ($message->author_id !== $this->me()) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can only change your own messages.');
        }

        return $message;
    }

    /**
     * @param  list<string>  $ids
     * @return list<string>
     */
    private function checkedMembers(array $ids, bool $includesMe = true): array
    {
        $ids = array_values(array_unique($ids));
        if (count($ids) > Room::MAX_MEMBERS) {
            throw new ProblemException(422, 'too-many', 'Too many people', 'Group chats can have up to 250 people.');
        }
        foreach ($ids as $id) {
            if ((! $includesMe || $id !== $this->me()) && ! $this->people->isColleague($id)) {
                throw new ProblemException(422, 'not-a-colleague', 'Can’t add them', 'You can only add people on your team.');
            }
        }

        return $ids;
    }

    /** Tells the other members (not muted ones), without the message text in the email. */
    private function notify(Room $room, ChatMessage $message, string $body): void
    {
        $me = $this->me();
        $others = array_values(array_diff($room->members, [$me]));
        if ($others === []) {
            return;
        }
        $muted = $room->muted;
        $names = $this->people->names([$me]);
        $mentioned = [];
        preg_match_all('/@\[[^\]\n]{1,120}\]\(([0-9a-f-]{36})\)/i', $body, $m);
        foreach ($m[1] as $id) {
            $mentioned[strtolower($id)] = true;
        }
        $recipients = array_values(array_filter($others, fn (string $id): bool => ! in_array($id, $muted, true) || isset($mentioned[$id])));
        $this->people->notify($recipients, (new NewChatMessage(
            $names[$me] ?? 'Someone',
            $room->kind === 'group' ? $room->name : null,
            $room->id,
            $message->id,
        ))->withBrand($this->organisations->mailBrand()));
    }
}
