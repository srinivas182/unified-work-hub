<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Services;

use App\Modules\Inbox\Data\ParsedEmail;
use App\Support\Security\Lookalike;

/**
 * Phishing warnings for incoming email (Sprint 54B, ADR-0152), shown above the
 * message in plain words. It never hides or deletes anything: people decide,
 * and can report it.
 *
 * - The sender checks (SPF, DKIM, DMARC) our receiving server made.
 * - A sender address that imitates a bank, a brand or the company's own.
 * - A name that says it's a brand when the address isn't the brand's.
 * - Replies that would go to a different address from the sender's.
 * - Links whose words show one site but go to another.
 */
final class MailSafety
{
    /**
     * @param  list<string>  $ownDomains  the company's own email domains
     * @return list<array{kind: string, text: string}>
     */
    public function assess(ParsedEmail $email, array $ownDomains): array
    {
        $warnings = [];
        $domain = self::domainOf($email->fromEmail);
        if ($domain === '' || in_array($domain, $ownDomains, true)) {
            return []; // our own colleagues
        }

        $auth = self::auth($email->authResults);
        if (($auth['dmarc'] ?? null) === 'fail' || (($auth['spf'] ?? null) === 'fail' && ($auth['dkim'] ?? null) !== 'pass')) {
            $warnings[] = ['kind' => 'sender_checks', 'text' => "This email failed the sender checks, so it may not really be from {$domain}."];
        }

        $brand = Lookalike::domain($domain);
        if ($brand !== null) {
            $warnings[] = ['kind' => 'lookalike_brand', 'text' => "The address {$domain} looks like {$brand}, but it isn’t theirs."];
        } else {
            foreach ($ownDomains as $own) {
                if (Lookalike::similar(self::label($domain), self::label($own))) {
                    $warnings[] = ['kind' => 'lookalike_own', 'text' => "The address {$domain} looks like your own ({$own}), but it’s different."];
                    break;
                }
            }
        }

        $named = $email->fromName !== null ? Lookalike::name($email->fromName) : null;
        if ($named !== null && $brand === null && Lookalike::name(self::label($domain)) !== $named) {
            $warnings[] = ['kind' => 'name_mismatch', 'text' => "The name says {$named}, but the email came from {$domain}."];
        }

        if ($email->replyTo !== null && self::domainOf($email->replyTo) !== '' && self::domainOf($email->replyTo) !== $domain) {
            $warnings[] = ['kind' => 'reply_elsewhere', 'text' => 'Replies would go to '.self::domainOf($email->replyTo).", not {$domain}."];
        }

        foreach (self::mismatchedLinks($email->html) as [$shown, $real]) {
            $warnings[] = ['kind' => 'link_mismatch', 'text' => "A link shows {$shown} but goes to {$real}."];
            break; // one is enough to be careful
        }

        return $warnings;
    }

    /** @return array<string, string> e.g. ['spf' => 'pass', 'dkim' => 'fail', 'dmarc' => 'fail'] */
    public static function auth(?string $header): array
    {
        if ($header === null) {
            return [];
        }
        preg_match_all('/\b(spf|dkim|dmarc)\s*=\s*([a-z]+)/i', $header, $m, PREG_SET_ORDER);
        $out = [];
        foreach ($m as [, $method, $result]) {
            $method = strtolower($method);
            $out[$method] ??= strtolower($result); // the first result for each check
        }

        return $out;
    }

    /**
     * Links whose visible words name a different site from where they go.
     *
     * @return list<array{0: string, 1: string}>
     */
    public static function mismatchedLinks(?string $html): array
    {
        if ($html === null || $html === '' || ! str_contains($html, '<a')) {
            return [];
        }
        $out = [];
        $doc = new \DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?>'.mb_substr($html, 0, 500_000), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        foreach ($doc->getElementsByTagName('a') as $a) {
            $href = trim($a->getAttribute('href'));
            $text = trim((string) $a->textContent);
            if (! preg_match('#^https?://#i', $href) || ! preg_match('/([a-z0-9-]+\.)+[a-z]{2,}/i', $text, $shownMatch)) {
                continue;
            }
            $real = strtolower((string) parse_url($href, PHP_URL_HOST));
            $shown = strtolower(preg_replace('#^www\.#', '', $shownMatch[0]) ?? '');
            $realBare = preg_replace('#^www\.#', '', $real) ?? '';
            if ($real !== '' && $shown !== '' && $realBare !== $shown && ! str_ends_with($realBare, '.'.$shown)) {
                $out[] = [$shown, $realBare];
            }
        }

        return $out;
    }

    public static function domainOf(string $email): string
    {
        $at = strrpos($email, '@');

        return $at === false ? '' : mb_strtolower(trim(substr($email, $at + 1)));
    }

    /** "mail.ekasi.co.za" → "ekasi". */
    private static function label(string $domain): string
    {
        $labels = explode('.', $domain);
        $n = count($labels);
        if ($n >= 3 && strlen($labels[$n - 1]) === 2 && in_array($labels[$n - 2], ['co', 'org', 'gov', 'net', 'ac', 'com'], true)) {
            return $labels[$n - 3];
        }

        return $labels[max(0, $n - 2)];
    }
}
