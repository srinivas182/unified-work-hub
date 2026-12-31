<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Services;

use App\Modules\Inbox\Data\ParsedEmail;
use App\Modules\Inbox\Models\BlockedSender;
use App\Modules\Inbox\Models\Mailbox;
use App\Modules\Inbox\Models\Message;

/**
 * Spam protection for incoming email (Sprint 57G, ADR-0164). Readable addresses can be
 * guessed, so before an email is stored:
 *
 * - From a blocked sender or domain → dropped (no bounce, so spammers learn nothing).
 * - More than `per_sender_hourly_drop` from one sender to one forwarding address in an hour → dropped.
 * - More than `per_sender_hourly` in an hour, or failed sender checks (DMARC, or SPF
 *   without DKIM) → kept in Possible spam: no alerts, no automations, nothing lost.
 *
 * Email from the company's own domains is never treated as spam.
 */
final class SpamGuard
{
    public const OK = 'ok';

    public const SPAM = 'spam';

    public const DROP = 'drop';

    /** Big public email services: blocking one would block all its customers. */
    public const PUBLIC_DOMAINS = ['gmail.com', 'googlemail.com', 'outlook.com', 'hotmail.com', 'live.com', 'msn.com', 'yahoo.com', 'ymail.com',
        'icloud.com', 'me.com', 'aol.com', 'proton.me', 'protonmail.com', 'zoho.com', 'gmx.com', 'mail.com',
        'webmail.co.za', 'mweb.co.za', 'telkomsa.net', 'vodamail.co.za', 'iafrica.com', 'absamail.co.za', 'lantic.net'];

    /**
     * @param  list<string>  $ownDomains
     * @return array{verdict: string, reason: string|null}
     */
    public function check(Mailbox $mailbox, ParsedEmail $email, array $ownDomains): array
    {
        $from = mb_strtolower($email->fromEmail);
        $domain = MailSafety::domainOf($from);
        if ($domain === '' || in_array($domain, $ownDomains, true)) {
            return ['verdict' => self::OK, 'reason' => null];
        }

        $blocked = BlockedSender::query()
            ->when($mailbox->company_id === null, fn ($q) => $q->whereNull('company_id'), fn ($q) => $q->where('company_id', $mailbox->company_id))
            ->whereIn('address', [$from, '@'.$domain])->first();
        if ($blocked !== null) {
            $blocked->forceFill(['times_blocked' => $blocked->times_blocked + 1, 'last_blocked_at' => now()])->save();

            return ['verdict' => self::DROP, 'reason' => 'blocked'];
        }

        // The hourly limit is for our own forwarding addresses (the guessable ones); a connected
        // mailbox's first sync can bring many emails from one sender at once.
        $lastHour = $mailbox->kind !== Mailbox::KIND_FORWARDING ? 0 : Message::query()->where('mailbox_id', $mailbox->id)->where('direction', 'in')
            ->where('from_email', $email->fromEmail)->where('created_at', '>=', now()->subHour())->count();
        if ($lastHour >= (int) config('uwh.inbox.per_sender_hourly_drop')) {
            return ['verdict' => self::DROP, 'reason' => 'too_many'];
        }
        if ($lastHour >= (int) config('uwh.inbox.per_sender_hourly')) {
            return ['verdict' => self::SPAM, 'reason' => 'This sender sent a lot of emails in the last hour.'];
        }

        $auth = MailSafety::auth($email->authResults);
        if (($auth['dmarc'] ?? null) === 'fail' || (($auth['spf'] ?? null) === 'fail' && ($auth['dkim'] ?? null) !== 'pass')) {
            return ['verdict' => self::SPAM, 'reason' => "This email failed the sender checks, so it may not really be from {$domain}."];
        }

        return ['verdict' => self::OK, 'reason' => null];
    }
}
