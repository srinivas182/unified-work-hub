<?php

declare(strict_types=1);

namespace App\Support\Security;

use App\Support\Tenancy\TenantContextManager;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * A daily cap on email a workspace sends (Sprint 54B, ADR-0152), so a free
 * workspace can't be used to send phishing or spam in bulk from our servers.
 * New workspaces get a modest number until their first payment; HQ can raise
 * it. Over the cap, the email isn't sent, the workspace sees a notice, and it
 * starts again the next day (SAST).
 *
 * Listens to every email Laravel sends, so nothing can go round it. Email
 * sent outside a workspace (sign-up, HQ) has its own limits.
 */
final readonly class SendingLimit
{
    public function __construct(private TenantContextManager $tenancy, private SendingTrust $trust) {}

    /** False holds the email; null lets the next listener run (Laravel stops at the first answer). */
    public function handle(MessageSending $event): ?bool
    {
        $group = $this->tenancy->current()?->groupId;
        if ($group === null) {
            return null;
        }
        $recipients = count($event->message->getTo()) + count($event->message->getCc()) + count($event->message->getBcc());
        $key = self::key($group);
        $sent = (int) Cache::get($key, 0);
        $limit = $this->trust->dailyEmailLimit($group);
        if ($sent + max(1, $recipients) > $limit) {
            Cache::put(self::pausedKey($group), true, self::untilMidnight());
            SecurityAlerts::raise('sending.limit', 'medium', 'A workspace reached its daily email limit', ['limit' => $limit], $group);
            Log::warning('Workspace daily email limit reached; email held.', ['group' => $group, 'limit' => $limit]);

            return false;
        }
        Cache::put($key, $sent + max(1, $recipients), self::untilMidnight());

        return null;
    }

    /** Whether today's limit was reached, for a notice in the app. */
    public static function pausedToday(string $groupId): bool
    {
        return Cache::get(self::pausedKey($groupId)) === true;
    }

    public static function sentToday(string $groupId): int
    {
        return (int) Cache::get(self::key($groupId), 0);
    }

    private static function key(string $group): string
    {
        return 'sending:'.$group.':'.now('Africa/Johannesburg')->toDateString();
    }

    private static function pausedKey(string $group): string
    {
        return 'sending-paused:'.$group.':'.now('Africa/Johannesburg')->toDateString();
    }

    private static function untilMidnight(): \DateTimeInterface
    {
        return now('Africa/Johannesburg')->endOfDay()->addHour();
    }
}
