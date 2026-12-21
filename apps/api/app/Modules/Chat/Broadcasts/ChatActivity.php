<?php

declare(strict_types=1);

namespace App\Modules\Chat\Broadcasts;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;

/** Live update to each member: "there's a new message in this chat" (ids only). */
final class ChatActivity implements ShouldBroadcast
{
    public bool $afterCommit = true;

    /** @param list<string> $memberIds */
    public function __construct(public string $roomId, public string $messageId, public array $memberIds) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return array_map(fn (string $id): PrivateChannel => new PrivateChannel("user.{$id}"), $this->memberIds);
    }

    public function broadcastAs(): string
    {
        return 'chat.message';
    }

    /** @return array{room_id: string, message_id: string} */
    public function broadcastWith(): array
    {
        return ['room_id' => $this->roomId, 'message_id' => $this->messageId];
    }
}
