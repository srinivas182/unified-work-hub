<?php

declare(strict_types=1);

namespace App\Modules\Hq\Listeners;

use App\Modules\ControlPlane\Events\CustomerAdded;
use App\Modules\Hq\Services\Partners\Partners;

/** A new workspace that came with a partner's code becomes that partner's customer (Sprint 46A). */
final readonly class CreditReferringPartner
{
    public function __construct(private Partners $partners) {}

    public function handle(CustomerAdded $event): void
    {
        $this->partners->customerAdded($event->groupId, $event->referralCode);
    }
}
