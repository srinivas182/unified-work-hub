<?php

declare(strict_types=1);

namespace App\Modules\Chat\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** Someone wrote in a chat. Carries ids only; members load the message themselves. */
final readonly class ChatMessageSent
{
    use Dispatchable;

    /** @param list<string> $memberIds */
    public function __construct(
        public string $groupId,
        public string $roomId,
        public string $messageId,
        public string $authorId,
        public array $memberIds,
    ) {}
}
