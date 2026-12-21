<?php

declare(strict_types=1);

namespace App\Modules\Inbox\MailProviders;

use App\Modules\Inbox\Data\FetchBatch;
use App\Modules\Inbox\Models\Mailbox;

/**
 * A mailbox provider (Microsoft 365, Google). Mail is always fetched and sent
 * as raw MIME so every provider threads and cleans email the same way.
 */
interface MailProvider
{
    public function key(): string;

    /** App credentials are set for this deployment. */
    public function configured(): bool;

    public function authorizationUrl(string $state): string;

    /**
     * Swaps the code from the consent screen for tokens.
     *
     * @return array{address: string, credentials: array<string, mixed>}
     */
    public function connect(string $code): array;

    /** @throws MailboxNeedsReconnect */
    public function fetch(Mailbox $mailbox): FetchBatch;

    /**
     * Sends a reply. Returns the provider's id for it, if it gives one.
     *
     * @throws MailboxNeedsReconnect
     */
    public function send(Mailbox $mailbox, string $mime, ?string $threadKey): ?string;
}
