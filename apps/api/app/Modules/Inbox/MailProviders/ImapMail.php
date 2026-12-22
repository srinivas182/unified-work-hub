<?php

declare(strict_types=1);

namespace App\Modules\Inbox\MailProviders;

use App\Modules\Inbox\Data\FetchBatch;
use App\Modules\Inbox\Data\FetchedEmail;
use App\Modules\Inbox\Models\Mailbox;
use App\Support\Mail\SmtpServer;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * Any email account with IMAP and SMTP (Sprint 21A): email at a website host
 * (cPanel and most SA hosts), Gmail or Yahoo with an app password. New mail
 * is read from INBOX by message id; the first sync brings in only the most
 * recent emails. Replies go out through the account's own SMTP server.
 *
 * Cursor: "{uidvalidity}:{last uid}". If the server renumbers the folder
 * (a new uidvalidity) we start again from the most recent emails; an email
 * seen twice is stored once.
 */
final readonly class ImapMail implements MailProvider
{
    public const FIRST_SYNC = 20;

    public const PAGE = 25;

    public function __construct(private ImapConnector $imap, private SmtpServer $smtp) {}

    public function key(): string
    {
        return Mailbox::KIND_IMAP;
    }

    public function configured(): bool
    {
        return true;
    }

    public function authorizationUrl(string $state): string
    {
        throw new \LogicException('IMAP mailboxes connect with an address and password, not a sign-in page.');
    }

    public function connect(string $code): array
    {
        throw new \LogicException('IMAP mailboxes connect with an address and password, not a sign-in page.');
    }

    public function fetch(Mailbox $mailbox): FetchBatch
    {
        $c = $mailbox->credentials ?? [];
        try {
            $session = $this->imap->open((string) ($c['imap_host'] ?? ''), (int) ($c['imap_port'] ?? 993), (string) ($c['address'] ?? ''), (string) ($c['password'] ?? ''));
        } catch (\RuntimeException $e) {
            if ($e instanceof MailboxNeedsReconnect) {
                throw $e;
            }
            throw new \RuntimeException($e->getMessage(), 0, $e);
        }

        try {
            $status = $session->status();
            [$validity, $last] = self::cursor($mailbox->sync_cursor);
            if ($validity !== $status['uidvalidity'] || $last === null) {
                $recent = $session->uidsFrom(max(1, $status['uidnext'] - 500));
                $uids = array_slice($recent, -self::FIRST_SYNC);
                $more = false;
            } else {
                $newer = array_values(array_filter($session->uidsFrom($last + 1), fn (int $u): bool => $u > $last));
                $uids = array_slice($newer, 0, self::PAGE);
                $more = count($newer) > self::PAGE;
            }
            $emails = [];
            foreach ($session->raw($uids) as $uid => $raw) {
                $emails[] = new FetchedEmail($raw, null, "imap:{$status['uidvalidity']}:{$uid}");
            }
            $top = $uids === [] ? max(($last ?? 0), $status['uidnext'] - 1) : max($uids);

            return new FetchBatch($emails, $status['uidvalidity'].':'.$top, $more);
        } finally {
            $session->close();
        }
    }

    public function send(Mailbox $mailbox, string $mime, ?string $threadKey): ?string
    {
        $c = $mailbox->credentials ?? [];
        $port = (int) ($c['smtp_port'] ?? 465);
        try {
            $this->smtp->sendRaw((string) ($c['smtp_host'] ?? ''), $port, $port === 465 ? 'ssl' : 'tls', (string) ($c['address'] ?? ''), (string) ($c['password'] ?? ''), $mailbox->address, $mime);
        } catch (TransportExceptionInterface $e) {
            if (preg_match('/\b(535|534|530)\b|authenticat/i', $e->getMessage()) === 1) {
                throw new MailboxNeedsReconnect('The mail server stopped accepting the password.', 0, $e);
            }
            throw $e;
        }

        return null;
    }

    /** @return array{0: int|null, 1: int|null} uidvalidity, last uid */
    private static function cursor(?string $cursor): array
    {
        if ($cursor === null || preg_match('/^(\d+):(\d+)$/', $cursor, $m) !== 1) {
            return [null, null];
        }

        return [(int) $m[1], (int) $m[2]];
    }
}
