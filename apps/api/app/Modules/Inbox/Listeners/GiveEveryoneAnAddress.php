<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Listeners;

use App\Modules\Inbox\Contracts\ForwardingAddresses;
use App\Modules\Organisation\Events\CompanyCreated;
use App\Modules\Organisation\Events\GroupCreated;

/** Every new workspace and company gets its readable email address straight away (Sprint 57D). */
final readonly class GiveEveryoneAnAddress
{
    public function __construct(private ForwardingAddresses $addresses) {}

    public function handle(GroupCreated|CompanyCreated $event): void
    {
        if ($event instanceof GroupCreated) {
            $this->addresses->ensure($event->groupId, null, $event->slug, 'Group email');

            return;
        }
        $this->addresses->ensure($event->groupId, $event->companyId, $event->slug, $event->name.' email');
    }
}
