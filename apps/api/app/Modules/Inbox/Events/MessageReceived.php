<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A customer message (email or WhatsApp) arrived in a shared inbox. jobId is
 * set when the conversation is linked to a job, so Work can add it to the
 * job's history. No message content travels in the event: only ids, the
 * channel and the subject.
 */
final readonly class MessageReceived
{
    use Dispatchable;

    public function __construct(
        public string $groupId,
        public ?string $companyId,
        public string $conversationId,
        public string $messageId,
        public bool $newConversation,
        public ?string $jobId,
        public ?string $jobCompanyId,
        public string $subject,
        public string $channel = 'email',
    ) {}
}
