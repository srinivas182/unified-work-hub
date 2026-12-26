<?php

declare(strict_types=1);

namespace App\Support\Security;

use App\Support\Tenancy\TenantContextManager;
use Illuminate\Mail\Events\MessageSending;
use Symfony\Component\Mime\Address;

/**
 * "Report this email" on every email a workspace sends from our own address
 * (Sprint 54B, ADR-0152). The link carries a signed reference to the
 * workspace, so HQ knows who sent it without anyone guessing other ids. The
 * report lands with HQ, who decide on a quarantine (two people, ADR-0084).
 *
 * Emails sent from a company's own mailbox or domain don't get it: those
 * come from the company, and their provider handles abuse reports.
 */
final readonly class AbuseReportLink
{
    public function __construct(private TenantContextManager $tenancy) {}

    /** Adds the link; never stops the email (returns nothing, so other listeners still run). */
    public function handle(MessageSending $event): void
    {
        $group = $this->tenancy->current()?->groupId;
        $message = $event->message;
        if ($group === null || ! self::fromUs($message->getFrom())) {
            return;
        }
        $url = self::url($group);
        $message->getHeaders()->addTextHeader('X-Report-Abuse', $url);
        $html = $message->getHtmlBody();
        if (is_string($html) && $html !== '') {
            $footer = '<p style="margin:24px 0 0;font:12px Arial,Helvetica,sans-serif;color:#888">Didn’t expect this email? <a href="'
                .htmlspecialchars($url, ENT_QUOTES | ENT_HTML5).'" style="color:#888">Report it</a> to Unified Work Hub.</p>';
            $message->html(str_contains($html, '</body>') ? str_replace('</body>', $footer.'</body>', $html) : $html.$footer);
        }
        $text = $message->getTextBody();
        if (is_string($text) && $text !== '') {
            $message->text($text."\n\n—\nDidn’t expect this email? Report it: {$url}");
        }
    }

    public static function url(string $groupId): string
    {
        return 'https://app.'.config('uwh.platform_domain').'/report-abuse?r='.self::sign($groupId, now()->getTimestamp());
    }

    /** `v1.<base64url {g, t}>.<base64url HMAC>`, signed with the edge key that cells and the control plane share. */
    public static function sign(string $groupId, int $at): string
    {
        $payload = self::b64((string) json_encode(['g' => $groupId, 't' => $at]));

        return 'v1.'.$payload.'.'.self::b64(hash_hmac('sha256', 'abuse.'.$payload, (string) config('uwh.edge.key'), true));
    }

    /** The workspace a reference points at, if it's genuine and under a year old. */
    public static function verify(string $ref): ?string
    {
        $parts = explode('.', $ref);
        $key = (string) config('uwh.edge.key');
        if (count($parts) !== 3 || $parts[0] !== 'v1' || $key === '' || strlen($ref) > 400) {
            return null;
        }
        $expected = self::b64(hash_hmac('sha256', 'abuse.'.$parts[1], $key, true));
        if (! hash_equals($expected, $parts[2])) {
            return null;
        }
        $data = json_decode((string) base64_decode(strtr($parts[1], '-_', '+/'), true), true);
        if (! is_array($data) || ! is_string($data['g'] ?? null) || ! is_int($data['t'] ?? null) || $data['t'] < now()->subYear()->getTimestamp()) {
            return null;
        }

        return $data['g'];
    }

    /** @param array<Address> $from */
    private static function fromUs(array $from): bool
    {
        $ours = mb_strtolower((string) config('mail.from.address'));
        $oursDomain = substr($ours, (int) strrpos($ours, '@') + 1);
        foreach ($from as $a) {
            $address = mb_strtolower($a->getAddress());
            if ($oursDomain !== '' && str_ends_with($address, '@'.$oursDomain)) {
                return true;
            }
        }

        return false;
    }

    private static function b64(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
