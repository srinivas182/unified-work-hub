<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Contracts;

/**
 * Lets another module own forwarding-style addresses ({slug}.{token}@in.…).
 * The Inbox reads the email; a handler tagged with TAG that recognises the
 * token receives it. Handlers find their own workspace from the token.
 */
interface InboundMailHandler
{
    public const TAG = 'inbox.inbound-mail-handlers';

    public function handles(string $token): bool;

    public function receive(string $token, string $recipient, InboundEmail $email): void;
}
