<?php

declare(strict_types=1);

namespace App\Support\Security;

/**
 * How many emails a workspace may send a day (Sprint 54B, ADR-0152). Bound by
 * the Organisation module, which knows the package; defaults to the new limit.
 */
interface SendingTrust
{
    public function dailyEmailLimit(string $groupId): int;
}
