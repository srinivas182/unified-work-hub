<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A person replied to a customer from the Inbox (Sprint 26-0). Sent only for
 * conversations linked to a job, so the Service desk can show the reply on the
 * ticket. Automated replies (sent on another module's behalf) don't raise it.
 * Only ids travel in the event.
 */
final readonly class ReplySent
{
    use Dispatchable;

    public function __construct(
        public string $groupId,
        public string $conversationId,
        public string $messageId,
        public string $jobId,
        public ?string $userId,
    ) {}
}
