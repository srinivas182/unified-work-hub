<?php

declare(strict_types=1);

namespace App\Modules\Desk\Contracts;

use App\Modules\Work\Contracts\JobRef;

/** Other modules opening support tickets (Sprint 25B: the Inbox turns an email or WhatsApp into a ticket). */
interface Tickets
{
    /** Whether the company has the service desk turned on. */
    public function enabled(string $companyId): bool;

    /**
     * Opens a ticket for the signed-in person from a conversation; replies on the ticket go back through it.
     */
    public function fromConversation(string $companyId, string $title, ?string $description, string $channel, ?string $name, ?string $email, ?string $phone,
        ?string $clientId, ?string $ownerId, string $sourceModule, string $sourceId, string $sourceLabel): JobRef;
}
