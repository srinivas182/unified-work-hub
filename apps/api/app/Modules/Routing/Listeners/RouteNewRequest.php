<?php

declare(strict_types=1);

namespace App\Modules\Routing\Listeners;

use App\Modules\Inbox\Events\MessageReceived;
use App\Modules\Routing\Jobs\RouteConversation;

/** A new conversation in the group's inbox (not a company's) goes through the front door. */
final readonly class RouteNewRequest
{
    public function handle(MessageReceived $event): void
    {
        if ($event->newConversation && $event->companyId === null && $event->jobId === null) {
            RouteConversation::dispatch($event->groupId, $event->conversationId)->afterCommit();
        }
    }
}
