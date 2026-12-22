<?php

declare(strict_types=1);

namespace App\Modules\Inbox\MailProviders;

use Webklex\PHPIMAP\Config;
use Webklex\PHPIMAP\Connection\Protocols\ImapProtocol;
use Webklex\PHPIMAP\IMAP;

/**
 * Opens IMAP sessions (port 993 with SSL, or 143 with STARTTLS). Replaced
 * with a fake in tests. Check the host with PublicHost before calling.
 */
class ImapConnector
{
    /** @throws MailboxNeedsReconnect when the server refuses the sign-in */
    public function open(string $host, int $port, string $username, string $password): ImapSession
    {
        $protocol = new ImapProtocol(Config::make(), true, $port === 143 ? 'starttls' : 'ssl');
        $protocol->setConnectionTimeout(15);
        try {
            $protocol->connect($host, $port);
        } catch (\Throwable $e) {
            throw new \RuntimeException("We couldn’t reach {$host} on port {$port}. Check the server name and port.", 0, $e);
        }
        try {
            $protocol->login($username, $password)->validatedData();
        } catch (\Throwable $e) {
            throw new MailboxNeedsReconnect('The mail server didn’t accept that email address and password.', 0, $e);
        }

        return new class($protocol) implements ImapSession
        {
            public function __construct(private readonly ImapProtocol $protocol) {}

            public function status(): array
            {
                $data = $this->protocol->selectFolder('INBOX')->validatedData();

                return ['uidvalidity' => (int) (is_array($data) ? ($data['uidvalidity'] ?? 0) : 0), 'uidnext' => (int) (is_array($data) ? ($data['uidnext'] ?? 0) : 0)];
            }

            public function uidsFrom(int $uid): array
            {
                $data = $this->protocol->search(['UID', max(1, $uid).':*'], IMAP::ST_UID)->validatedData();
                $uids = array_values(array_filter(array_map('intval', is_array($data) ? $data : []), fn (int $u): bool => $u >= $uid));
                sort($uids);

                return $uids;
            }

            public function raw(array $uids): array
            {
                if ($uids === []) {
                    return [];
                }
                $data = $this->protocol->fetch(['RFC822'], $uids, null, IMAP::ST_UID)->validatedData();
                $out = [];
                foreach (is_array($data) ? $data : [] as $uid => $raw) {
                    if (is_string($raw)) {
                        $out[(int) $uid] = $raw;
                    }
                }

                return $out;
            }

            public function close(): void
            {
                try {
                    $this->protocol->logout();
                } catch (\Throwable) {
                    // Already gone.
                }
            }
        };
    }
}
