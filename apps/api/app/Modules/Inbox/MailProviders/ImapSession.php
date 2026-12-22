<?php

declare(strict_types=1);

namespace App\Modules\Inbox\MailProviders;

/** A signed-in IMAP session on a mailbox's INBOX folder. */
interface ImapSession
{
    /** @return array{uidvalidity: int, uidnext: int} */
    public function status(): array;

    /**
     * Message ids (UIDs) from this one up, oldest first.
     *
     * @return list<int>
     */
    public function uidsFrom(int $uid): array;

    /**
     * Raw MIME of each message.
     *
     * @param  list<int>  $uids
     * @return array<int, string> uid => raw email
     */
    public function raw(array $uids): array;

    public function close(): void;
}
