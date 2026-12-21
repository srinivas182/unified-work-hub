<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Broadcasts;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;

/**
 * Live update for a company's inbox (or the group's, key "group"): a
 * conversation changed. Ids only; screens reload it through the API.
 */
final class InboxChanged implements ShouldBroadcast
{
    public bool $afterCommit = true;

    public function __construct(public ?string $companyId, public string $conversationId) {}

    public static function channelKey(?string $companyId): string
    {
        return $companyId ?? 'group';
    }

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('inbox.'.self::channelKey($this->companyId))];
    }

    public function broadcastAs(): string
    {
        return 'conversation.changed';
    }

    /** @return array{conversation_id: string} */
    public function broadcastWith(): array
    {
        return ['conversation_id' => $this->conversationId];
    }
}
