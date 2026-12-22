<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Inbox\MailProviders\ImapConnector;
use App\Modules\Inbox\MailProviders\ImapSession;
use App\Modules\Inbox\MailProviders\MailboxNeedsReconnect;

/** A pretend IMAP server with numbered messages. */
final class FakeImap extends ImapConnector
{
    /** @var array<int, string> uid => raw */
    public array $messages = [];

    public int $validity = 7;

    public ?string $password = 'right';

    public array $opened = [];

    public function open(string $host, int $port, string $username, string $password): ImapSession
    {
        $this->opened[] = [$host, $port, $username];
        if ($password !== $this->password) {
            throw new MailboxNeedsReconnect('refused');
        }
        $server = $this;

        return new class($server) implements ImapSession
        {
            public function __construct(private FakeImap $server) {}

            public function status(): array
            {
                return ['uidvalidity' => $this->server->validity, 'uidnext' => ($this->server->messages === [] ? 0 : max(array_keys($this->server->messages))) + 1];
            }

            public function uidsFrom(int $uid): array
            {
                $uids = array_values(array_filter(array_keys($this->server->messages), fn (int $u): bool => $u >= $uid));
                sort($uids);

                return $uids;
            }

            public function raw(array $uids): array
            {
                return array_intersect_key($this->server->messages, array_flip($uids));
            }

            public function close(): void {}
        };
    }
}
