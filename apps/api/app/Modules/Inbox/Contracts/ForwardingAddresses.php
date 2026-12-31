<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Contracts;

/**
 * Readable forwarding addresses (Sprint 57D): every group and company gets one, like
 * gatsheni-holdings@in.… or ekasi-it-solutions@in.…, made automatically. Safe to call again.
 */
interface ForwardingAddresses
{
    /** Makes sure the group (companyId null) or company has a readable address; returns it. */
    public function ensure(string $groupId, ?string $companyId, string $slug, string $name): string;
}
