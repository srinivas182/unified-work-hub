<?php

declare(strict_types=1);

namespace App\Support\Mail;

use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\RawMessage;

/**
 * A customer's own mail server: sign in to check the details, or send a raw
 * email through it. Replaced with a fake in tests. Check the host with
 * PublicHost before calling.
 */
class SmtpServer
{
    /** @return string|null a plain-language problem, or null when sign-in worked */
    public function problem(string $host, int $port, string $encryption, string $username, string $password): ?string
    {
        $transport = $this->transport($host, $port, $encryption, $username, $password);
        try {
            $transport->start();
            $transport->stop();

            return null;
        } catch (TransportExceptionInterface $e) {
            return self::explain($e->getMessage(), $host, $port);
        }
    }

    /**
     * Sends raw MIME to the addresses in its To, Cc and Bcc headers.
     *
     * @throws TransportExceptionInterface
     */
    public function sendRaw(string $host, int $port, string $encryption, string $username, string $password, string $from, string $mime): void
    {
        $recipients = array_map(fn (string $a): Address => new Address($a), self::recipients($mime));
        if ($recipients === []) {
            throw new \InvalidArgumentException('The email has no recipients.');
        }
        $this->transport($host, $port, $encryption, $username, $password)->send(new RawMessage($mime), new Envelope(new Address($from), $recipients));
    }

    /**
     * Addresses in the To, Cc and Bcc headers of raw MIME.
     *
     * @return list<string>
     */
    public static function recipients(string $mime): array
    {
        $headers = preg_split("/\r?\n\r?\n/", $mime, 2)[0] ?? '';
        $headers = (string) preg_replace("/\r?\n[ \t]+/", ' ', $headers);
        $found = [];
        foreach (preg_split("/\r?\n/", $headers) ?: [] as $line) {
            if (preg_match('/^(To|Cc|Bcc):(.*)$/i', $line, $m) === 1 && preg_match_all("/[A-Z0-9._%+'-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i", $m[2], $emails) > 0) {
                foreach ($emails[0] as $email) {
                    $found[strtolower($email)] = $email;
                }
            }
        }

        return array_values($found);
    }

    private function transport(string $host, int $port, string $encryption, string $username, string $password): EsmtpTransport
    {
        $transport = new EsmtpTransport($host, $port, $encryption === 'ssl');
        $stream = $transport->getStream();
        if ($stream instanceof SocketStream) {
            $stream->setTimeout(15);
        }
        if ($encryption === 'none') {
            $transport->setAutoTls(false);
        }
        $transport->setUsername($username);
        $transport->setPassword($password);

        return $transport;
    }

    private static function explain(string $message, string $host, int $port): string
    {
        if (preg_match('/\b(535|534|530)\b|authenticat/i', $message) === 1) {
            return 'The mail server didn’t accept that username and password.';
        }
        if (preg_match('/timed out|refused|getaddrinfo|unable to connect|Connection could not be established/i', $message) === 1) {
            return "We couldn’t reach {$host} on port {$port}. Check the server name, port and security setting.";
        }

        return 'The mail server said: '.mb_substr($message, 0, 160);
    }
}
