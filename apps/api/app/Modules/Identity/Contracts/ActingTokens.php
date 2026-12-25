<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

/**
 * A short-lived sign-in for one person in one workspace, so the assistant can
 * act for them when they message from WhatsApp (Sprint 47B-3, ADR-0138). It
 * goes through the normal API, permissions and audit; it lasts minutes and is
 * deleted straight after use.
 */
interface ActingTokens
{
    /** @return string|null the plain token, or null when the person can't act in this workspace */
    public function issue(string $userId, string $groupId, int $minutes = 5): ?string;

    public function revoke(string $plainToken): void;
}
