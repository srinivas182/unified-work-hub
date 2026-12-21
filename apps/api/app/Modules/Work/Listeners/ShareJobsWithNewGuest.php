<?php

declare(strict_types=1);

namespace App\Modules\Work\Listeners;

use App\Modules\Identity\Events\InvitationAccepted;
use App\Modules\Work\Services\JobSharing;

/** A guest invited from a job accepted: share that job with them. */
final readonly class ShareJobsWithNewGuest
{
    public function __construct(private JobSharing $sharing) {}

    public function handle(InvitationAccepted $event): void
    {
        $this->sharing->grantPending($event->invitationId, $event->userId);
    }
}
