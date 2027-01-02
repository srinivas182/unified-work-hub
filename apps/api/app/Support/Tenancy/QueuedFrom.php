<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

/**
 * Which workspace dispatched the queued job that is running now. Jobs start
 * without a tenant context on purpose, so this is a label only: it never
 * grants access. The test server uses it to keep a background email (a
 * password reset, a "please sign" link) on the right workspace's Test emails page.
 */
final class QueuedFrom
{
    private ?string $groupId = null;

    public function groupId(): ?string
    {
        return $this->groupId;
    }

    public function set(?string $groupId): void
    {
        $this->groupId = $groupId;
    }
}
