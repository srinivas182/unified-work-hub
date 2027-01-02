<?php

declare(strict_types=1);

namespace App\Support\Security;

use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Mime\Address;

/**
 * Never sends email to addresses that can't exist (2 Jan 2027): the reserved names .invalid, .test,
 * .example and .localhost, and example.com/.net/.org (RFC 2606, RFC 6761). Sample people on test
 * servers use them; sending would only bounce, and repeated bounces hurt the sending reputation
 * with Brevo. Such recipients are dropped and logged; an email left with nobody isn't sent.
 */
final class ReservedAddressGuard
{
    private const RESERVED_ENDINGS = ['.invalid', '.test', '.example', '.localhost'];

    private const RESERVED_DOMAINS = ['example.com', 'example.net', 'example.org'];

    /** False holds the email; null lets the next listener run. */
    public function handle(MessageSending $event): ?bool
    {
        $message = $event->message;
        $skipped = [];
        $keep = function (array $addresses) use (&$skipped): array {
            return array_values(array_filter($addresses, function (Address $a) use (&$skipped): bool {
                if (self::reserved($a->getAddress())) {
                    $skipped[] = $a->getAddress();

                    return false;
                }

                return true;
            }));
        };
        $to = $keep($message->getTo());
        $cc = $keep($message->getCc());
        $bcc = $keep($message->getBcc());
        if ($skipped === []) {
            return null;
        }
        Log::info('mail.skipped-reserved', ['to' => $skipped, 'subject' => $message->getSubject()]);
        $html = $message->getHtmlBody();
        $text = $message->getTextBody();
        $body = is_string($text) && $text !== '' ? $text : (is_string($html) ? self::plain($html) : '');
        event(new ReservedRecipientsSkipped($skipped, (string) $message->getSubject(), $body));
        if ($to === [] && $cc === [] && $bcc === []) {
            return false;
        }
        $message->to(...$to)->cc(...$cc)->bcc(...$bcc);

        return null;
    }

    /** HTML to readable text, keeping link addresses next to their words. */
    private static function plain(string $html): string
    {
        $html = (string) preg_replace('/<a\s[^>]*href="([^"]+)"[^>]*>(.*?)<\/a>/is', '$2 ($1)', $html);
        $html = (string) preg_replace('/<(br|\/p|\/div|\/tr|\/h\d)[^>]*>/i', "\n", $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5);

        return trim((string) preg_replace("/\n\s*\n+/", "\n\n", (string) preg_replace('/[ \t]+/', ' ', $text)));
    }

    public static function reserved(string $address): bool
    {
        $domain = strtolower((string) substr(strrchr($address, '@') ?: '', 1));
        if ($domain === '') {
            return false;
        }
        foreach (self::RESERVED_ENDINGS as $ending) {
            if ($domain === ltrim($ending, '.') || str_ends_with($domain, $ending)) {
                return true;
            }
        }
        foreach (self::RESERVED_DOMAINS as $reserved) {
            if ($domain === $reserved || str_ends_with($domain, '.'.$reserved)) {
                return true;
            }
        }

        return false;
    }
}
