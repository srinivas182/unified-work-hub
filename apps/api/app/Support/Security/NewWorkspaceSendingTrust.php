<?php

declare(strict_types=1);

namespace App\Support\Security;

/**
 * The daily email limit where no package is known: the control plane (HQ, sign-up and partner
 * emails) and anywhere the Organisation module isn't loaded. Uses the limit for new workspaces.
 * Without a default, the sending-limit listener couldn't be built there and every email failed.
 */
final class NewWorkspaceSendingTrust implements SendingTrust
{
    public function dailyEmailLimit(string $groupId): int
    {
        return (int) config('uwh.sending.new_daily_limit', 300);
    }
}
